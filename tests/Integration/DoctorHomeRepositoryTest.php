<?php

declare(strict_types=1);

use Pediacare\Core\Database;
use Pediacare\Repositories\ChildRepository;
use Pediacare\Repositories\DoctorHomeRepository;
use Pediacare\Repositories\MigrationRepository;
use Pediacare\Repositories\PurokRepository;
use Pediacare\Repositories\UserRepository;
use Pediacare\Services\MigrationService;
use Pediacare\Validation\ChildValidator;
use PHPUnit\Framework\TestCase;

final class DoctorHomeRepositoryTest extends TestCase
{
    private PDO $pdo;
    private array $users = [];
    private array $children = [];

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
        foreach (['me' => 'DOCTOR', 'other' => 'DOCTOR'] as $key => $role) {
            $users->insert('FAKE ' . $key, $prefix . $key . '@example.invalid', 'FAKE_UNUSED_HASH', $role);
            $this->users[$key] = (int) $users->findByEmail($prefix . $key . '@example.invalid')['id'];
        }
        (new PurokRepository($this->pdo))->insert($prefix . ' Purok');
        $purok = (string) $this->pdo->lastInsertId();
        foreach (['older', 'severe', 'mild', 'archived'] as $index => $key) {
            $input = require dirname(__DIR__) . '/Fixtures/child.php';
            $input['purok_id'] = $purok;
            $input['first_name'] = 'FAKE ' . $key;
            $input['date_of_birth'] = '2025-01-01';
            $data = (new ChildValidator())->validate($input, new DateTimeImmutable('2026-10-11'), false);
            $this->children[$key] = (new ChildRepository($this->pdo))->insert($data + [
                'record_no' => 'PC-2092-' . str_pad((string) ($this->users['me'] * 10 + $index), 5, '0', STR_PAD_LEFT),
                'created_by' => $this->users['me']]);
        }
        $this->pdo->prepare('UPDATE children SET archived_at = NOW() WHERE id = :id')->execute(['id' => $this->children['archived']]);
        $this->pdo->commit();
    }

    protected function tearDown(): void
    {
        if (!isset($this->pdo) || $this->users === []) {
            return;
        }
        foreach (['DELETE FROM measurements WHERE measured_by = :id', 'DELETE FROM visits WHERE attended_by = :id'] as $sql) {
            foreach ($this->users as $id) {
                $this->pdo->prepare($sql)->execute(['id' => $id]);
            }
        }
        $this->pdo->prepare('DELETE FROM children WHERE created_by = :id')->execute(['id' => $this->users['me']]);
        foreach ($this->users as $id) {
            $this->pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $id]);
        }
    }

    public function test_AC21_underweight_list_uses_latest_measurement_severe_first_and_skips_archived(): void
    {
        $this->measure('older', '2026-01-01', '-2.50', 'Underweight');
        $this->measure('older', '2026-05-01', '-1.00', 'Normal');
        $this->measure('mild', '2026-05-01', '-2.20', 'Underweight');
        $this->measure('severe', '2026-05-01', '-3.20', 'Severely underweight');
        $this->measure('archived', '2026-05-01', '-3.90', 'Severely underweight');
        // The query reads all children; look only at this test's children, in the returned order.
        $ids = array_map('intval', array_column((new DoctorHomeRepository($this->pdo))->underweightChildren(1000), 'id'));
        self::assertSame([$this->children['severe'], $this->children['mild']], array_values(array_intersect($ids, $this->children)));
    }

    public function test_AC16_recent_referrals_are_only_the_doctors_own(): void
    {
        $this->visit('mild', 'me', 1, '2026-05-01');
        $this->visit('severe', 'me', 1, '2026-06-01');
        $this->visit('severe', 'me', 0, '2026-06-02');
        $this->visit('mild', 'other', 1, '2026-06-03');
        $this->visit('archived', 'me', 1, '2026-06-04');
        $rows = (new DoctorHomeRepository($this->pdo))->referralsBy($this->users['me'], 10);
        self::assertSame(['2026-06-01', '2026-05-01'], array_column($rows, 'visit_date'));
    }

    private function measure(string $child, string $date, string $z, string $status): void
    {
        $this->pdo->prepare('INSERT INTO measurements (child_id, measured_at, weight_kg, height_cm, position, age_months, bmi,
            wfa_z, wfa_status, measured_by) VALUES (:child, :date, 8.00, 70.0, \'LYING\', 14, 16.33, :z, :status, :actor)')
            ->execute(['child' => $this->children[$child], 'date' => $date, 'z' => $z, 'status' => $status, 'actor' => $this->users['me']]);
    }

    private function visit(string $child, string $user, int $referred, string $date): void
    {
        $this->pdo->prepare('INSERT INTO visits (child_id, visit_date, reason, referred, referred_to, attended_by)
            VALUES (:child, :date, \'FAKE reason\', :referred, :referred_to, :user)')->execute(['child' => $this->children[$child],
            'date' => $date, 'referred' => $referred, 'referred_to' => $referred === 1 ? 'FAKE Hospital' : null, 'user' => $this->users[$user]]);
    }
}
