<?php

declare(strict_types=1);

namespace Pediacare\Repositories;

use LogicException;
use PDO;

class AppointmentRepository
{
    private const SELECT = "SELECT a.*, d.name AS doctor_name, c.record_no,
        CONCAT_WS(' ', c.first_name, NULLIF(c.middle_name, ''), c.last_name, NULLIF(c.suffix, '')) AS child_name
        FROM appointments a JOIN users d ON d.id = a.doctor_id JOIN children c ON c.id = a.child_id";

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array{id: int|string, name: string}> active Doctor accounts */
    public function activeDoctors(): array
    {
        $statement = $this->pdo->prepare("SELECT id, name FROM users WHERE role = 'DOCTOR' AND active = 1 ORDER BY name, id");
        $statement->execute();

        return $statement->fetchAll();
    }

    public function isActiveDoctor(int $userId): bool
    {
        $statement = $this->pdo->prepare("SELECT 1 FROM users WHERE id = :id AND role = 'DOCTOR' AND active = 1");
        $statement->execute(['id' => $userId]);

        return $statement->fetchColumn() !== false;
    }

    /** @return list<array<string, mixed>> */
    public function forChild(int $childId): array
    {
        $statement = $this->pdo->prepare(self::SELECT . ' WHERE a.child_id = :child_id ORDER BY a.scheduled_at DESC, a.id DESC');
        $statement->execute(['child_id' => $childId]);

        return $statement->fetchAll();
    }

    /** @param array{date: string, doctor_id: string, status: string} $filters */
    public function count(array $filters): int
    {
        [$where, $parameters] = $this->where($filters);
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM appointments a JOIN children c ON c.id = a.child_id' . $where);
        $statement->execute($parameters);

        return (int) $statement->fetchColumn();
    }

    /** @param array{date: string, doctor_id: string, status: string} $filters */
    public function page(array $filters, int $limit, int $offset): array
    {
        [$where, $parameters] = $this->where($filters);
        $statement = $this->pdo->prepare(self::SELECT . $where . ' ORDER BY a.scheduled_at, a.id LIMIT :limit OFFSET :offset');
        foreach ($parameters as $name => $value) {
            $statement->bindValue($name, $value);
        }
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->bindValue('offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    /** @return list<array<string, mixed>> one doctor's Scheduled appointments on a date, in time order (AC-16) */
    public function scheduledForDoctorOn(int $doctorId, string $date): array
    {
        $statement = $this->pdo->prepare(self::SELECT . " WHERE a.doctor_id = :doctor_id AND a.status = 'SCHEDULED'
            AND a.scheduled_at >= :day_start AND a.scheduled_at < :day_end AND c.archived_at IS NULL
            ORDER BY a.scheduled_at, a.id");
        $statement->execute(['doctor_id' => $doctorId, 'day_start' => $date . ' 00:00:00',
            'day_end' => date('Y-m-d', (int) strtotime($date . ' +1 day')) . ' 00:00:00']);

        return $statement->fetchAll();
    }

    public function insert(array $data): int
    {
        $this->requireTransaction();
        $statement = $this->pdo->prepare('INSERT INTO appointments (child_id, doctor_id, scheduled_at, reason, notes, booked_by)
            VALUES (:child_id, :doctor_id, :scheduled_at, :reason, :notes, :booked_by)');
        $statement->execute($data);

        return (int) $this->pdo->lastInsertId();
    }

    public function lock(int $id): ?array
    {
        $this->requireTransaction();
        $statement = $this->pdo->prepare('SELECT * FROM appointments WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    public function setStatus(int $id, string $status, ?int $visitId = null): void
    {
        $this->requireTransaction();
        $statement = $this->pdo->prepare('UPDATE appointments SET status = :status, visit_id = :visit_id WHERE id = :id');
        $statement->execute(['status' => $status, 'visit_id' => $visitId, 'id' => $id]);
    }

    private function where(array $filters): array
    {
        $where = ' WHERE a.scheduled_at >= :day_start AND a.scheduled_at < :day_end AND c.archived_at IS NULL';
        $parameters = ['day_start' => $filters['date'] . ' 00:00:00',
            'day_end' => date('Y-m-d', (int) strtotime($filters['date'] . ' +1 day')) . ' 00:00:00'];
        if ($filters['doctor_id'] !== '') {
            $where .= ' AND a.doctor_id = :doctor_id';
            $parameters['doctor_id'] = (int) $filters['doctor_id'];
        }
        if ($filters['status'] !== '') {
            $where .= ' AND a.status = :status';
            $parameters['status'] = $filters['status'];
        }

        return [$where, $parameters];
    }

    private function requireTransaction(): void
    {
        if (!$this->pdo->inTransaction()) {
            throw new LogicException('Appointment changes require a transaction.');
        }
    }
}
