<?php

declare(strict_types=1);

use Pediacare\Domain\Enums\AppointmentStatus;
use Pediacare\Repositories\AppointmentRepository;
use Pediacare\Repositories\AuditRepository;
use Pediacare\Repositories\ChildRepository;
use Pediacare\Repositories\SupplementRepository;
use Pediacare\Repositories\VisitRepository;
use Pediacare\Services\AppointmentService;
use Pediacare\Services\VisitService;
use Pediacare\Support\AuditLogger;
use Pediacare\Validation\AppointmentValidator;
use Pediacare\Validation\VisitValidator;
use PHPUnit\Framework\TestCase;

final class AppointmentWorkflowTest extends TestCase
{
    private PDO $pdo;
    private ChildRepository $children;
    private AppointmentRepository $appointments;
    private AuditRepository $audit;
    private AppointmentService $service;
    private bool $active = false;
    private array $events = [];
    private array $child = ['id' => 9, 'date_of_birth' => '2025-01-01', 'archived_at' => null];
    private array $appointment = ['id' => 5, 'child_id' => 9, 'doctor_id' => 30, 'status' => 'SCHEDULED'];

    protected function setUp(): void
    {
        $this->pdo = $this->createMock(PDO::class);
        $this->pdo->method('inTransaction')->willReturnCallback(fn (): bool => $this->active);
        $this->pdo->method('beginTransaction')->willReturnCallback(function (): bool {
            $this->events[] = 'begin';
            return $this->active = true;
        });
        $this->pdo->method('commit')->willReturnCallback(function (): bool {
            $this->events[] = 'commit';
            $this->active = false;
            return true;
        });
        $this->pdo->method('rollBack')->willReturnCallback(function (): bool {
            $this->events[] = 'rollback';
            $this->active = false;
            return true;
        });
        $this->children = $this->createMock(ChildRepository::class);
        $this->children->method('lockById')->willReturnCallback(fn (int $id): ?array => $id === 9 ? $this->child : null);
        $this->appointments = $this->createMock(AppointmentRepository::class);
        $this->appointments->method('lock')->willReturnCallback(fn (int $id): ?array => $id === 5 ? $this->appointment : null);
        $this->appointments->method('isActiveDoctor')->willReturnCallback(static fn (int $id): bool => in_array($id, [30, 31], true));
        $this->audit = $this->createMock(AuditRepository::class);
        $this->service = new AppointmentService($this->pdo, $this->children, $this->appointments,
            new AppointmentValidator(), new AuditLogger($this->audit));
    }

    public function test_AC17_only_scheduled_appointments_can_change_status_once(): void
    {
        foreach ([AppointmentStatus::COMPLETED, AppointmentStatus::CANCELLED, AppointmentStatus::NO_SHOW] as $next) {
            self::assertTrue(AppointmentStatus::SCHEDULED->canMoveTo($next));
            foreach ([AppointmentStatus::COMPLETED, AppointmentStatus::CANCELLED, AppointmentStatus::NO_SHOW] as $final) {
                self::assertFalse($final->canMoveTo($next), $final->value . ' → ' . $next->value);
            }
        }
        self::assertFalse(AppointmentStatus::SCHEDULED->canMoveTo(AppointmentStatus::SCHEDULED));
        self::assertSame('No-show', AppointmentStatus::NO_SHOW->label());
    }

    public function test_AC17_booking_saves_a_scheduled_appointment_with_audit_in_one_transaction(): void
    {
        $this->appointments->expects(self::once())->method('insert')->willReturnCallback(function (array $row): int {
            self::assertTrue($this->active);
            self::assertEquals(['child_id' => 9, 'doctor_id' => 30, 'scheduled_at' => '2026-12-20 09:30:00',
                'reason' => 'FAKE follow-up', 'notes' => null, 'booked_by' => 7],
                array_intersect_key($row, array_flip(['child_id', 'doctor_id', 'scheduled_at', 'reason', 'notes', 'booked_by'])));
            return 44;
        });
        $this->audit->expects(self::once())->method('insert')->willReturnCallback(function (int $user, string $action, string $entity, int $id, string $changes): void {
            self::assertTrue($this->active);
            self::assertSame([7, 'CREATE', 'appointments', 44], [$user, $action, $entity, $id]);
            self::assertStringContainsString('"status":"SCHEDULED"', $changes);
        });
        self::assertSame(44, $this->service->book('9', ['doctor_id' => '30', 'scheduled_date' => '2026-12-20',
            'scheduled_time' => '09:30', 'reason' => ' FAKE follow-up ', 'notes' => ''], 7, new DateTimeImmutable('2026-12-15')));
        self::assertSame(['begin', 'commit'], $this->events);
    }

    public function test_AC17_booking_rejects_inactive_doctor_past_day_bad_time_and_archived_child(): void
    {
        $this->appointments->expects(self::never())->method('insert');
        $base = ['doctor_id' => '30', 'scheduled_date' => '2026-12-15', 'scheduled_time' => '08:00', 'reason' => 'FAKE'];
        $cases = [
            'not a doctor' => [['doctor_id' => '99'] + $base, 'active doctor'],
            'past day' => [['scheduled_date' => '2026-12-14'] + $base, 'today or a later date'],
            'bad time' => [['scheduled_time' => '25:00'] + $base, 'valid appointment time'],
            'no reason' => [['reason' => ''] + $base, 'Enter Reason'],
        ];
        foreach ($cases as $name => [$input, $message]) {
            try {
                $this->service->book('9', $input, 7, new DateTimeImmutable('2026-12-15'));
                self::fail('Expected rejection: ' . $name);
            } catch (InvalidArgumentException $error) {
                self::assertStringContainsString($message, $error->getMessage(), $name);
            }
        }
        $this->child['archived_at'] = '2026-01-01 00:00:00';
        $this->expectExceptionMessage('Restore this child record');
        $this->service->book('9', $base, 7, new DateTimeImmutable('2026-12-15'));
    }

    public function test_AC17_staff_mark_no_show_or_cancelled_with_audit(): void
    {
        $this->appointments->expects(self::once())->method('setStatus')->with(5, 'NO_SHOW', null);
        $this->audit->expects(self::once())->method('insert')->with(7, 'UPDATE', 'appointments', 5,
            '{"before":{"status":"SCHEDULED"},"after":{"status":"NO_SHOW"}}', null);
        self::assertSame(9, $this->service->changeStatus('5', ['status' => 'NO_SHOW'], 7, 'STAFF'));
    }

    public function test_AC17_completed_is_not_set_by_hand_and_final_states_do_not_change(): void
    {
        $this->appointments->expects(self::never())->method('setStatus');
        try {
            $this->service->changeStatus('5', ['status' => 'COMPLETED'], 7, 'STAFF');
            self::fail('Completed must come from a visit.');
        } catch (InvalidArgumentException $error) {
            self::assertStringContainsString('Cancelled or No-show', $error->getMessage());
        }
        $this->appointment['status'] = 'CANCELLED';
        $this->expectExceptionMessage('already cancelled');
        $this->service->changeStatus('5', ['status' => 'NO_SHOW'], 7, 'STAFF');
    }

    public function test_AC17_a_doctor_changes_only_their_own_appointments_and_bhw_cannot_change_status(): void
    {
        $this->appointments->expects(self::once())->method('setStatus')->with(5, 'CANCELLED', null);
        foreach ([[31, 'DOCTOR'], [7, 'BHW'], [7, 'VIEWER']] as [$user, $role]) {
            try {
                $this->service->changeStatus('5', ['status' => 'CANCELLED'], $user, $role);
                self::fail('Expected access denied for ' . $role);
            } catch (DomainException) {
                self::assertSame('rollback', end($this->events));
            }
        }
        $this->service->changeStatus('5', ['status' => 'CANCELLED'], 30, 'DOCTOR');
        self::assertTrue(AppointmentService::canChange(['status' => 'SCHEDULED', 'doctor_id' => 30], 30, 'DOCTOR'));
        self::assertFalse(AppointmentService::canChange(['status' => 'SCHEDULED', 'doctor_id' => 30], 31, 'DOCTOR'));
        self::assertFalse(AppointmentService::canChange(['status' => 'SCHEDULED', 'doctor_id' => 30], 7, 'BHW'));
        self::assertFalse(AppointmentService::canChange(['status' => 'NO_SHOW', 'doctor_id' => 30], 7, 'STAFF'));
    }

    public function test_AC17_recording_a_visit_completes_and_links_the_appointment_in_the_same_transaction(): void
    {
        $visits = $this->createMock(VisitRepository::class);
        $visits->expects(self::once())->method('insert')->willReturnCallback(function (): int {
            $this->events[] = 'visit';
            return 77;
        });
        $this->appointments->expects(self::once())->method('setStatus')->willReturnCallback(function (int $id, string $status, ?int $visit): void {
            self::assertTrue($this->active);
            self::assertSame([5, 'COMPLETED', 77], [$id, $status, $visit]);
            $this->events[] = 'complete';
        });
        $entities = [];
        $this->audit->method('insert')->willReturnCallback(function (int $user, string $action, string $entity) use (&$entities): void {
            $entities[] = $action . ' ' . $entity;
        });
        $visitService = new VisitService($this->pdo, $this->children, $visits, $this->createMock(SupplementRepository::class),
            new VisitValidator(), new AuditLogger($this->audit), $this->service);
        $visitService->record('9', $this->visitInput() + ['appointment_id' => '5'], 30, new DateTimeImmutable('2026-12-15'), 'DOCTOR');
        self::assertSame(['begin', 'visit', 'complete', 'commit'], $this->events);
        self::assertSame(['CREATE visits', 'UPDATE appointments'], $entities);
    }

    public function test_AC17_visit_is_not_saved_when_the_appointment_cannot_be_completed(): void
    {
        $visits = $this->createMock(VisitRepository::class);
        $visits->method('insert')->willReturn(77);
        $this->appointments->expects(self::never())->method('setStatus');
        $visitService = new VisitService($this->pdo, $this->children, $visits, $this->createMock(SupplementRepository::class),
            new VisitValidator(), new AuditLogger($this->audit), $this->service);
        $cases = [
            'another doctor' => [fn () => null, 31, 'DOCTOR', DomainException::class],
            'other child' => [fn () => $this->appointment['child_id'] = 10, 7, 'STAFF', InvalidArgumentException::class],
            'already no-show' => [fn () => $this->appointment = ['child_id' => 9, 'status' => 'NO_SHOW'] + $this->appointment, 7, 'STAFF', InvalidArgumentException::class],
            'missing role' => [fn () => null, 7, null, InvalidArgumentException::class],
        ];
        foreach ($cases as $name => [$arrange, $user, $role, $exception]) {
            $arrange();
            $this->events = [];
            try {
                $visitService->record('9', $this->visitInput() + ['appointment_id' => '5'], $user, new DateTimeImmutable('2026-12-15'), $role);
                self::fail('Expected failure: ' . $name);
            } catch (Throwable $error) {
                self::assertInstanceOf($exception, $error, $name);
                self::assertNotContains('commit', $this->events, $name);
            }
        }
        // Unknown appointment reports the appointment, not the child, as missing.
        $this->expectExceptionMessage('Appointment not found.');
        $visitService->record('9', $this->visitInput() + ['appointment_id' => '6'], 7, new DateTimeImmutable('2026-12-15'), 'STAFF');
    }

    public function test_AC17_list_filters_are_validated(): void
    {
        $validator = new AppointmentValidator();
        self::assertSame(['date' => '2026-12-15', 'doctor_id' => '', 'status' => 'NO_SHOW', 'page' => 1],
            $validator->filters(['status' => 'NO_SHOW'], new DateTimeImmutable('2026-12-15')));
        foreach ([['date' => '2026-02-30'], ['doctor_id' => 'x'], ['status' => 'LATE'], ['page' => '0']] as $query) {
            try {
                $validator->filters($query);
                self::fail('Expected rejection: ' . json_encode($query));
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    private function visitInput(): array
    {
        return ['visit_date' => '2026-12-15', 'reason' => 'FAKE check-up', 'referred' => '0'];
    }
}
