<?php

declare(strict_types=1);

namespace Pediacare\Services;

use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use LogicException;
use OutOfBoundsException;
use PDO;
use Pediacare\Domain\Enums\AppointmentStatus;
use Pediacare\Domain\Enums\AuditAction;
use Pediacare\Repositories\AppointmentRepository;
use Pediacare\Repositories\ChildRepository;
use Pediacare\Support\AuditLogger;
use Pediacare\Support\Permissions;
use Pediacare\Validation\AppointmentValidator;
use Throwable;

/**
 * Spec 002 §4.2. A DomainException means the signed-in user may not change this appointment
 * (spec §3: a Doctor manages only their own appointments).
 */
final class AppointmentService
{
    private const PAGE_SIZE = 25;

    public function __construct(
        private readonly PDO $pdo,
        private readonly ChildRepository $children,
        private readonly AppointmentRepository $appointments,
        private readonly AppointmentValidator $validator,
        private readonly AuditLogger $audit
    ) {
    }

    /** @return list<array{id: int|string, name: string}> */
    public function doctors(): array
    {
        return $this->appointments->activeDoctors();
    }

    /** @return list<array<string, mixed>> */
    public function forChild(int $childId): array
    {
        return $this->appointments->forChild($childId);
    }

    /** @return list<array<string, mixed>> */
    public function scheduledForDoctorOn(int $doctorId, DateTimeImmutable $day): array
    {
        return $this->appointments->scheduledForDoctorOn($doctorId, $day->format('Y-m-d'));
    }

    public function list(array $query, ?DateTimeImmutable $today = null): array
    {
        $filters = $this->validator->filters($query, $today);
        $total = $this->appointments->count($filters);
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $filters['page'] = min($filters['page'], $pages);
        $offset = ($filters['page'] - 1) * self::PAGE_SIZE;
        $rows = $this->appointments->page($filters, self::PAGE_SIZE, $offset);

        return ['appointments' => $rows, 'filters' => $filters, 'total' => $total, 'page' => $filters['page'],
            'pages' => $pages, 'from' => $total === 0 ? 0 : $offset + 1, 'to' => $offset + count($rows)];
    }

    public function book(string $childId, array $input, int $actor, ?DateTimeImmutable $today = null): int
    {
        if (!$this->isId($childId)) {
            throw new OutOfBoundsException('Child record not found.');
        }
        if ($actor < 1) {
            throw new InvalidArgumentException('Sign in again before saving.');
        }
        $data = $this->validator->booking($input, $today);

        return $this->transaction(function () use ($childId, $data, $actor): int {
            $child = $this->children->lockById((int) $childId) ?? throw new OutOfBoundsException('Child record not found.');
            if ($child['archived_at'] !== null) {
                throw new InvalidArgumentException('Restore this child record before booking an appointment.');
            }
            if (!$this->appointments->isActiveDoctor($data['doctor_id'])) {
                throw new InvalidArgumentException('Choose an active doctor.');
            }
            $row = $data + ['child_id' => (int) $childId, 'booked_by' => $actor];
            $id = $this->appointments->insert($row);
            $this->audit->log($actor, AuditAction::CREATE, 'appointments', $id, [], $row + ['status' => AppointmentStatus::SCHEDULED->value]);

            return $id;
        });
    }

    /** Cancel or mark No-show. Returns the child ID. */
    public function changeStatus(string $appointmentId, array $input, int $actor, string $role): int
    {
        if (!$this->isId($appointmentId)) {
            throw new OutOfBoundsException('Appointment not found.');
        }
        $status = $this->validator->manualStatus($input);

        return $this->transaction(function () use ($appointmentId, $status, $actor, $role): int {
            $row = $this->lockChangeable((int) $appointmentId, $actor, $role, $status);
            $this->appointments->setStatus((int) $appointmentId, $status->value);
            $this->audit->log($actor, AuditAction::UPDATE, 'appointments', (int) $appointmentId,
                ['status' => $row['status']], ['status' => $status->value]);

            return (int) $row['child_id'];
        });
    }

    /**
     * Marks an appointment Completed and links the visit. Runs inside the caller's visit transaction (AC-17).
     */
    public function completeWithVisit(int $appointmentId, int $childId, int $visitId, int $actor, string $role): void
    {
        if (!$this->pdo->inTransaction()) {
            throw new LogicException('Completing an appointment requires the visit transaction.');
        }
        try {
            $row = $this->lockChangeable($appointmentId, $actor, $role, AppointmentStatus::COMPLETED);
        } catch (OutOfBoundsException) {
            throw new InvalidArgumentException('Appointment not found.');
        }
        if ((int) $row['child_id'] !== $childId) {
            throw new InvalidArgumentException('This appointment is for another child.');
        }
        $this->appointments->setStatus($appointmentId, AppointmentStatus::COMPLETED->value, $visitId);
        $this->audit->log($actor, AuditAction::UPDATE, 'appointments', $appointmentId,
            ['status' => $row['status'], 'visit_id' => null],
            ['status' => AppointmentStatus::COMPLETED->value, 'visit_id' => $visitId]);
    }

    /** Whether the user may change this appointment, for showing buttons. The service checks again on save. */
    public static function canChange(array $appointment, int $userId, string $role): bool
    {
        return $appointment['status'] === AppointmentStatus::SCHEDULED->value
            && Permissions::allows($role, 'appointments.status')
            && ($role !== 'DOCTOR' || (int) $appointment['doctor_id'] === $userId);
    }

    private function lockChangeable(int $appointmentId, int $actor, string $role, AppointmentStatus $next): array
    {
        if ($actor < 1) {
            throw new InvalidArgumentException('Sign in again before saving.');
        }
        $row = $this->appointments->lock($appointmentId) ?? throw new OutOfBoundsException('Appointment not found.');
        if (!Permissions::allows($role, 'appointments.status')
            || ($role === 'DOCTOR' && (int) $row['doctor_id'] !== $actor)) {
            throw new DomainException('You can only update your own appointments.');
        }
        if (!AppointmentStatus::from($row['status'])->canMoveTo($next)) {
            throw new InvalidArgumentException('This appointment is already '
                . strtolower(AppointmentStatus::from($row['status'])->label()) . '.');
        }

        return $row;
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     */
    private function transaction(callable $work): mixed
    {
        if ($this->pdo->inTransaction()) {
            throw new LogicException('Appointment changes must own their transaction.');
        }
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();

            return $result;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    private function isId(string $value): bool
    {
        return preg_match('/\A[1-9][0-9]{0,9}\z/', $value) === 1 && (float) $value <= 4294967295;
    }
}
