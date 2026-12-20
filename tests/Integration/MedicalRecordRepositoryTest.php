<?php

declare(strict_types=1);

use Pediacare\Core\Database;
use Pediacare\Repositories\AuditRepository;
use Pediacare\Repositories\ChildRepository;
use Pediacare\Repositories\MedicalRecordRepository;
use Pediacare\Repositories\MigrationRepository;
use Pediacare\Repositories\PurokRepository;
use Pediacare\Repositories\UserRepository;
use Pediacare\Services\MedicalRecordService;
use Pediacare\Services\MigrationService;
use Pediacare\Support\AuditLogger;
use Pediacare\Validation\ChildValidator;
use Pediacare\Validation\MedicalRecordValidator;
use PHPUnit\Framework\TestCase;

final class MedicalRecordRepositoryTest extends TestCase
{
    private PDO $pdo;
    private int $actor;
    private int $child;
    private MedicalRecordService $service;

    protected function setUp(): void
    {
        $path = getenv('PEDIACARE_TEST_CONFIG') ?: dirname(__DIR__, 2) . '/config/config.local.php';
        if (!is_file($path)) {
            self::markTestSkipped('Configure pediacare_test to run MySQL integration tests.');
        }
        $config = (require $path)['database'];
        self::assertSame('pediacare_test', $config['test_name']);
        self::assertNotSame($config['name'], $config['test_name']);
        $config['name'] = $config['test_name'];
        $this->pdo = Database::connect($config);
        (new MigrationService(new MigrationRepository($this->pdo)))->run(dirname(__DIR__, 2) . '/database/migrations');
        $prefix = 'FAKE' . strtoupper(bin2hex(random_bytes(4)));
        $this->pdo->beginTransaction();
        $users = new UserRepository($this->pdo);
        $users->insert('FAKE Medical Doctor', $prefix . '@example.invalid', 'FAKE_UNUSED_HASH', 'DOCTOR');
        $this->actor = (int) $users->findByEmail($prefix . '@example.invalid')['id'];
        (new PurokRepository($this->pdo))->insert($prefix . ' Purok');
        $input = require dirname(__DIR__) . '/Fixtures/child.php';
        $input['purok_id'] = (string) $this->pdo->lastInsertId();
        $input['date_of_birth'] = '2025-01-01';
        $data = (new ChildValidator())->validate($input, new DateTimeImmutable('2026-10-11'), false);
        $this->child = (new ChildRepository($this->pdo))->insert($data + [
            'record_no' => 'PC-2096-' . str_pad((string) $this->actor, 5, '0', STR_PAD_LEFT), 'created_by' => $this->actor]);
        $this->pdo->commit();
        $this->service = new MedicalRecordService($this->pdo, new ChildRepository($this->pdo),
            new MedicalRecordRepository($this->pdo), new MedicalRecordValidator(), new AuditLogger(new AuditRepository($this->pdo)));
    }

    protected function tearDown(): void
    {
        if (!isset($this->pdo)) {
            return;
        }
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
        if (!isset($this->actor)) {
            return;
        }
        foreach (['DELETE FROM allergies WHERE recorded_by = :id', 'DELETE FROM conditions WHERE recorded_by = :id',
            'DELETE FROM medications WHERE recorded_by = :id', 'DELETE FROM audit_logs WHERE user_id = :id',
            'DELETE FROM children WHERE created_by = :id', 'DELETE FROM users WHERE id = :id'] as $sql) {
            $this->pdo->prepare($sql)->execute(['id' => $this->actor]);
        }
    }

    public function test_AC18_create_update_archive_each_store_an_audit_entry(): void
    {
        $child = (string) $this->child;
        $allergy = $this->service->create('allergies', $child, ['allergen' => 'FAKE shrimp', 'allergy_type' => 'FOOD',
            'severity' => 'SEVERE', 'reaction' => 'FAKE swelling'], $this->actor);
        $condition = $this->service->create('conditions', $child, ['name' => 'FAKE asthma', 'status' => 'ACTIVE',
            'diagnosed_on' => '2025-03-01'], $this->actor);
        $medication = $this->service->create('medications', $child, ['medicine' => 'FAKE salbutamol', 'dose' => '2 mg',
            'frequency' => 'Three times a day', 'start_date' => '2025-03-01'], $this->actor);
        $this->service->update('conditions', $child, (string) $condition, ['name' => 'FAKE asthma', 'status' => 'RESOLVED',
            'diagnosed_on' => '2025-03-01'], $this->actor);
        $this->service->archive('medications', $child, (string) $medication, $this->actor);

        $records = $this->service->forChild($this->child);
        self::assertSame(['FAKE shrimp'], array_column($records['allergies'], 'allergen'));
        self::assertSame(['RESOLVED'], array_column($records['conditions'], 'status'));
        self::assertSame([], $records['medications']);
        self::assertSame([$allergy], array_map('intval', array_column($this->service->severeAllergies($this->child), 'id')));

        $statement = $this->pdo->prepare('SELECT entity, action, entity_id FROM audit_logs WHERE user_id = :id ORDER BY id');
        $statement->execute(['id' => $this->actor]);
        self::assertSame([
            ['allergies', 'CREATE', $allergy], ['conditions', 'CREATE', $condition], ['medications', 'CREATE', $medication],
            ['conditions', 'UPDATE', $condition], ['medications', 'ARCHIVE', $medication],
        ], array_map(static fn (array $row): array => [$row['entity'], $row['action'], (int) $row['entity_id']], $statement->fetchAll()));
        $archived = $this->pdo->prepare('SELECT archived_at FROM medications WHERE id = :id');
        $archived->execute(['id' => $medication]);
        self::assertNotNull($archived->fetchColumn(), 'Archived medication is kept in the database.');
    }
}
