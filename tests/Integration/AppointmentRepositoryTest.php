<?php

declare(strict_types=1);

use Pediacare\Core\Database;
use Pediacare\Repositories\AppointmentRepository;
use Pediacare\Repositories\AuditRepository;
use Pediacare\Repositories\ChildRepository;
use Pediacare\Repositories\MigrationRepository;
use Pediacare\Repositories\PurokRepository;
use Pediacare\Repositories\SupplementRepository;
use Pediacare\Repositories\UserRepository;
use Pediacare\Repositories\VisitRepository;
use Pediacare\Services\AppointmentService;
use Pediacare\Services\MigrationService;
use Pediacare\Services\VisitService;
use Pediacare\Support\AuditLogger;
use Pediacare\Validation\AppointmentValidator;
use Pediacare\Validation\ChildValidator;
use Pediacare\Validation\VisitValidator;
use PHPUnit\Framework\TestCase;

final class AppointmentRepositoryTest extends TestCase
{
    private PDO $pdo;
    private array $users = [];
    private int $child;
    private AppointmentService $service;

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
        foreach (['staff' => 'STAFF', 'doctorA' => 'DOCTOR', 'doctorB' => 'DOCTOR'] as $key => $role) {
            $users->insert('FAKE ' . $key, $prefix . $key . '@example.invalid', 'FAKE_UNUSED_HASH', $role);
            $this->users[$key] = (int) $users->findByEmail($prefix . $key . '@example.invalid')['id'];
        }
        (new PurokRepository($this->pdo))->insert($prefix . ' Purok');
        $input = require dirname(__DIR__) . '/Fixtures/child.php';
        $input['purok_id'] = (string) $this->pdo->lastInsertId();
        $input['date_of_birth'] = '2025-01-01';
        $data = (new ChildValidator())->validate($input, new DateTimeImmutable('2026-10-11'), false);
        $this->child = (new ChildRepository($this->pdo))->insert($data + [
            'record_no' => 'PC-2093-' . str_pad((string) $this->users['staff'], 5, '0', STR_PAD_LEFT), 'created_by' => $this->users['staff']]);
        $this->pdo->commit();
        $this->service = new AppointmentService($this->pdo, new ChildRepository($this->pdo), new AppointmentRepository($this->pdo),
            new AppointmentValidator(), new AuditLogger(new AuditRepository($this->pdo)));
    }

    protected function tearDown(): void
    {
        if (!isset($this->pdo) || $this->users === []) {
            return;
        }
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
        $staff = $this->users['staff'];
        $this->pdo->prepare('DELETE FROM appointments WHERE child_id IN (SELECT id FROM children WHERE created_by = :id)')->execute(['id' => $staff]);
        $this->pdo->prepare('DELETE FROM visits WHERE child_id IN (SELECT id FROM children WHERE created_by = :id)')->execute(['id' => $staff]);
        foreach ($this->users as $id) {
            $this->pdo->prepare('DELETE FROM audit_logs WHERE user_id = :id')->execute(['id' => $id]);
        }
        $this->pdo->prepare('DELETE FROM children WHERE created_by = :id')->execute(['id' => $staff]);
        foreach ($this->users as $id) {
            $this->pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $id]);
        }
    }

    public function test_AC16_AC17_booking_listing_doctor_day_and_completion_through_a_visit(): void
    {
        $today = new DateTimeImmutable('2099-03-10');
        $book = fn (string $doctor, string $date, string $time, int $actor): int => $this->service->book((string) $this->child,
            ['doctor_id' => (string) $this->users[$doctor], 'scheduled_date' => $date, 'scheduled_time' => $time,
                'reason' => 'FAKE ' . $time], $actor, $today);
        $late = $book('doctorA', '2099-03-10', '15:00', $this->users['staff']);
        $early = $book('doctorA', '2099-03-10', '08:30', $this->users['doctorA']);
        $otherDoctor = $book('doctorB', '2099-03-10', '09:00', $this->users['staff']);
        $tomorrow = $book('doctorA', '2099-03-11', '08:00', $this->users['staff']);
        $cancelled = $book('doctorA', '2099-03-10', '10:00', $this->users['staff']);
        $this->service->changeStatus((string) $cancelled, ['status' => 'CANCELLED'], $this->users['staff'], 'STAFF');

        // AC-16: today's Scheduled appointments for one doctor, in time order, and no other doctor's.
        self::assertSame([$early, $late], array_map('intval', array_column(
            $this->service->scheduledForDoctorOn($this->users['doctorA'], $today), 'id')));

        $list = $this->service->list(['date' => '2099-03-10', 'doctor_id' => (string) $this->users['doctorA']]);
        self::assertSame([$early, $cancelled, $late], array_map('intval', array_column($list['appointments'], 'id')));
        $noShow = $this->service->list(['date' => '2099-03-10', 'status' => 'CANCELLED']);
        self::assertSame([$cancelled], array_map('intval', array_column($noShow['appointments'], 'id')));

        // AC-17: completing through a visit links the visit in the same transaction.
        $visits = new VisitService($this->pdo, new ChildRepository($this->pdo), new VisitRepository($this->pdo),
            new SupplementRepository($this->pdo), new VisitValidator(), new AuditLogger(new AuditRepository($this->pdo)), $this->service);
        $visitId = $visits->record((string) $this->child, ['visit_date' => '2026-10-11', 'reason' => 'FAKE check-up',
            'referred' => '0', 'appointment_id' => (string) $early], $this->users['doctorA'], new DateTimeImmutable('2026-10-11'), 'DOCTOR');
        $row = $this->pdo->prepare('SELECT status, visit_id FROM appointments WHERE id = :id');
        $row->execute(['id' => $early]);
        self::assertSame(['status' => 'COMPLETED', 'visit_id' => $visitId], array_map(
            static fn ($value) => is_numeric($value) ? (int) $value : $value, $row->fetch()));

        // A doctor cannot complete another doctor's appointment; the visit is rolled back.
        $before = (int) $this->pdo->query('SELECT COUNT(*) FROM visits')->fetchColumn();
        try {
            $visits->record((string) $this->child, ['visit_date' => '2026-10-11', 'reason' => 'FAKE', 'referred' => '0',
                'appointment_id' => (string) $otherDoctor], $this->users['doctorA'], new DateTimeImmutable('2026-10-11'), 'DOCTOR');
            self::fail('Expected access denied.');
        } catch (DomainException) {
        }
        self::assertSame($before, (int) $this->pdo->query('SELECT COUNT(*) FROM visits')->fetchColumn());
        self::assertSame(5, count($this->service->forChild($this->child)));
        self::assertContains($tomorrow, array_map('intval', array_column($this->service->list(['date' => '2099-03-11'])['appointments'], 'id')));
    }
}
