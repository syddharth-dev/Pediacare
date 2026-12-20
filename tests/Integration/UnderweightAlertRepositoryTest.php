<?php

declare(strict_types=1);

use Pediacare\Core\Database;
use Pediacare\Repositories\ChildRepository;
use Pediacare\Repositories\MeasurementRepository;
use Pediacare\Repositories\MigrationRepository;
use Pediacare\Repositories\PurokRepository;
use Pediacare\Repositories\UserRepository;
use Pediacare\Repositories\WhoLmsRepository;
use Pediacare\Services\GrowthHistoryService;
use Pediacare\Services\MigrationService;
use Pediacare\Validation\ChildValidator;
use PHPUnit\Framework\TestCase;

final class UnderweightAlertRepositoryTest extends TestCase
{
    private PDO $pdo;
    private int $actor;
    private int $child;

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
        $users->insert('FAKE Growth Staff', $prefix . '@example.invalid', 'FAKE_UNUSED_HASH', 'STAFF');
        $this->actor = (int) $users->findByEmail($prefix . '@example.invalid')['id'];
        (new PurokRepository($this->pdo))->insert($prefix . ' Purok');
        $input = require dirname(__DIR__) . '/Fixtures/child.php';
        $input['purok_id'] = (string) $this->pdo->lastInsertId();
        $input['date_of_birth'] = '2025-01-01';
        $data = (new ChildValidator())->validate($input, new DateTimeImmutable('2026-10-11'), false);
        $this->child = (new ChildRepository($this->pdo))->insert($data + [
            'record_no' => 'PC-2094-' . str_pad((string) $this->actor, 5, '0', STR_PAD_LEFT), 'created_by' => $this->actor]);
        $this->pdo->commit();
    }

    protected function tearDown(): void
    {
        if (!isset($this->pdo) || !isset($this->actor)) {
            return;
        }
        foreach (['DELETE FROM measurements WHERE measured_by = :id', 'DELETE FROM children WHERE created_by = :id',
            'DELETE FROM users WHERE id = :id'] as $sql) {
            $this->pdo->prepare($sql)->execute(['id' => $this->actor]);
        }
    }

    public function test_AC21_alert_follows_the_latest_measurement_only(): void
    {
        $service = new GrowthHistoryService(new MeasurementRepository($this->pdo), new WhoLmsRepository($this->pdo));
        self::assertNull($service->underweightAlert($this->child), 'No measurements, no alert.');

        $this->measure('2026-03-01', '-2.60', 'Underweight');
        self::assertSame('Underweight', $service->underweightAlert($this->child)?->status);

        $this->measure('2026-06-01', '-1.20', 'Normal');
        self::assertNull($service->underweightAlert($this->child), 'An older underweight result does not raise the alert.');

        // Same date: the later entry (higher ID) is the latest, as in the malnutrition list.
        $this->measure('2026-06-01', '-3.40', 'Severely underweight');
        $alert = $service->underweightAlert($this->child);
        self::assertSame(['Severely underweight', '-3.40', '2026-06-01', true],
            [$alert?->status, $alert?->zScore, $alert?->measuredAt, $alert?->severe]);
    }

    private function measure(string $date, string $z, string $status): void
    {
        $this->pdo->prepare('INSERT INTO measurements (child_id, measured_at, weight_kg, height_cm, position, age_months, bmi,
            wfa_z, wfa_status, measured_by) VALUES (:child, :date, 8.00, 70.0, \'LYING\', 14, 16.33, :z, :status, :actor)')
            ->execute(['child' => $this->child, 'date' => $date, 'z' => $z, 'status' => $status, 'actor' => $this->actor]);
    }
}
