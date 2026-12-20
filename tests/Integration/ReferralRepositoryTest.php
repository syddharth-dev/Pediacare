<?php

declare(strict_types=1);

use Pediacare\Core\Database;
use Pediacare\Repositories\ChildRepository;
use Pediacare\Repositories\MigrationRepository;
use Pediacare\Repositories\PurokRepository;
use Pediacare\Repositories\ReferralRepository;
use Pediacare\Repositories\UserRepository;
use Pediacare\Services\MigrationService;
use Pediacare\Services\ReferralReportService;
use Pediacare\Validation\ChildValidator;
use Pediacare\Validation\ReferralFilterValidator;
use PHPUnit\Framework\TestCase;

final class ReferralRepositoryTest extends TestCase
{
    private PDO $pdo;
    private int $actor;
    private array $puroks = [];
    private array $children = [];
    private array $visits = [];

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
        $prefix = 'fake' . bin2hex(random_bytes(4));
        $this->pdo->beginTransaction();
        $users = new UserRepository($this->pdo);
        $users->insert('FAKE Referral Doctor', $prefix . '@example.invalid', 'FAKE_UNUSED_HASH', 'DOCTOR');
        $this->actor = (int) $users->findByEmail($prefix . '@example.invalid')['id'];
        foreach (['a', 'b'] as $key) {
            (new PurokRepository($this->pdo))->insert($prefix . ' Purok ' . $key);
            $this->puroks[$key] = (int) $this->pdo->lastInsertId();
        }
        foreach (['active' => 'a', 'otherPurok' => 'b', 'archived' => 'a'] as $key => $purok) {
            $input = require dirname(__DIR__) . '/Fixtures/child.php';
            $input['purok_id'] = (string) $this->puroks[$purok];
            $input['first_name'] = 'FAKE ' . $key;
            $input['date_of_birth'] = '2025-01-01';
            $data = (new ChildValidator())->validate($input, new DateTimeImmutable('2026-10-11'), false);
            $this->children[$key] = (new ChildRepository($this->pdo))->insert($data + ['record_no' => 'PC-2091-'
                . str_pad((string) ($this->actor * 10 + count($this->children)), 5, '0', STR_PAD_LEFT), 'created_by' => $this->actor]);
        }
        $this->pdo->prepare('UPDATE children SET archived_at = NOW() WHERE id = :id')->execute(['id' => $this->children['archived']]);
        $this->pdo->commit();
        $visits = [
            'inRange' => ['active', '2099-01-10', 1, 'FAKE District Hospital'],
            'otherPurok' => ['otherPurok', '2099-01-11', 1, 'FAKE 50% Clinic'],
            'notReferred' => ['active', '2099-01-12', 0, null],
            'tooEarly' => ['active', '2098-12-31', 1, 'FAKE District Hospital'],
            'tooLate' => ['active', '2099-02-01', 1, 'FAKE District Hospital'],
            'archived' => ['archived', '2099-01-15', 1, 'FAKE RHU'],
        ];
        foreach ($visits as $key => [$child, $date, $referred, $place]) {
            $this->pdo->prepare('INSERT INTO visits (child_id, visit_date, reason, referred, referred_to, attended_by)
                VALUES (:child, :date, \'FAKE reason\', :referred, :place, :actor)')->execute(['child' => $this->children[$child],
                'date' => $date, 'referred' => $referred, 'place' => $place, 'actor' => $this->actor]);
            $this->visits[$key] = (int) $this->pdo->lastInsertId();
        }
    }

    protected function tearDown(): void
    {
        if (!isset($this->pdo) || !isset($this->actor)) {
            return;
        }
        foreach (['DELETE FROM visits WHERE attended_by = :id', 'DELETE FROM children WHERE created_by = :id'] as $sql) {
            $this->pdo->prepare($sql)->execute(['id' => $this->actor]);
        }
        foreach ($this->puroks as $id) {
            $this->pdo->prepare('DELETE FROM puroks WHERE id = :id')->execute(['id' => $id]);
        }
        $this->pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $this->actor]);
    }

    public function test_AC22_AC12_every_referred_visit_in_range_and_no_others(): void
    {
        $service = new ReferralReportService(new ReferralRepository($this->pdo), new ReferralFilterValidator());
        $ids = fn (array $query): array => array_map('intval', array_column(
            $service->list($query + ['from' => '2099-01-01', 'to' => '2099-01-31'], 'DOCTOR', true)['referrals'], 'id'));

        self::assertSame([$this->visits['otherPurok'], $this->visits['inRange']], $ids([]));
        self::assertSame([$this->visits['archived'], $this->visits['otherPurok'], $this->visits['inRange']], $ids(['include_archived' => '1']));
        self::assertSame([$this->visits['inRange']], $ids(['purok_id' => (string) $this->puroks['a']]));
        // "%" is matched literally, not as a wildcard.
        self::assertSame([$this->visits['otherPurok']], $ids(['referred_to' => '50%']));
        self::assertSame([], $ids(['referred_to' => '_']), '"_" is matched literally, not as any character.');
        self::assertSame([$this->visits['inRange']], $ids(['referred_to' => 'district']));
    }
}
