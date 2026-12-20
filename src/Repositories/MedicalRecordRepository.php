<?php

declare(strict_types=1);

namespace Pediacare\Repositories;

use InvalidArgumentException;
use LogicException;
use PDO;

/** SQL for allergies, conditions and medications. Table and column names come only from this map. */
class MedicalRecordRepository
{
    private const COLUMNS = [
        'allergies' => ['allergen', 'allergy_type', 'reaction', 'severity', 'noted_on'],
        'conditions' => ['name', 'diagnosed_on', 'status', 'notes'],
        'medications' => ['medicine', 'dose', 'frequency', 'start_date', 'end_date', 'prescribed_by'],
    ];

    private const ORDER = [
        'allergies' => "FIELD(r.severity, 'SEVERE', 'MODERATE', 'MILD'), r.allergen, r.id",
        'conditions' => "FIELD(r.status, 'ACTIVE', 'RESOLVED'), r.diagnosed_on DESC, r.id DESC",
        'medications' => 'r.start_date DESC, r.id DESC',
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> active (not archived) entries for one child */
    public function forChild(string $type, int $childId): array
    {
        $table = $this->table($type);
        $statement = $this->pdo->prepare('SELECT r.*, u.name AS recorded_by_name FROM ' . $table . ' r
            JOIN users u ON u.id = r.recorded_by WHERE r.child_id = :child_id AND r.archived_at IS NULL
            ORDER BY ' . self::ORDER[$type]);
        $statement->execute(['child_id' => $childId]);

        return $statement->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function severeAllergies(int $childId): array
    {
        $statement = $this->pdo->prepare("SELECT id, allergen, allergy_type, reaction FROM allergies
            WHERE child_id = :child_id AND severity = 'SEVERE' AND archived_at IS NULL ORDER BY allergen, id");
        $statement->execute(['child_id' => $childId]);

        return $statement->fetchAll();
    }

    public function find(string $type, int $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM ' . $this->table($type) . ' WHERE id = :id');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    public function lock(string $type, int $id): ?array
    {
        $this->requireTransaction();
        $statement = $this->pdo->prepare('SELECT * FROM ' . $this->table($type) . ' WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    public function insert(string $type, int $childId, array $data, int $actor): int
    {
        $this->requireTransaction();
        $columns = self::COLUMNS[$type] ?? throw new InvalidArgumentException('Unknown medical record type.');
        $values = $this->values($columns, $data);
        $statement = $this->pdo->prepare('INSERT INTO ' . $type . ' (child_id, ' . implode(', ', $columns)
            . ', recorded_by) VALUES (:child_id, :' . implode(', :', $columns) . ', :recorded_by)');
        $statement->execute($values + ['child_id' => $childId, 'recorded_by' => $actor]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(string $type, int $id, array $data): void
    {
        $this->requireTransaction();
        $columns = self::COLUMNS[$type] ?? throw new InvalidArgumentException('Unknown medical record type.');
        $assignments = implode(', ', array_map(static fn (string $column): string => $column . ' = :' . $column, $columns));
        $statement = $this->pdo->prepare('UPDATE ' . $type . ' SET ' . $assignments . ' WHERE id = :id');
        $statement->execute($this->values($columns, $data) + ['id' => $id]);
    }

    public function archive(string $type, int $id, string $archivedAt): void
    {
        $this->requireTransaction();
        $statement = $this->pdo->prepare('UPDATE ' . $this->table($type) . ' SET archived_at = :archived_at
            WHERE id = :id AND archived_at IS NULL');
        $statement->execute(['archived_at' => $archivedAt, 'id' => $id]);
    }

    private function table(string $type): string
    {
        if (!isset(self::COLUMNS[$type])) {
            throw new InvalidArgumentException('Unknown medical record type.');
        }

        return $type;
    }

    private function values(array $columns, array $data): array
    {
        $values = [];
        foreach ($columns as $column) {
            if (!array_key_exists($column, $data)) {
                throw new InvalidArgumentException('Medical record data is incomplete.');
            }
            $values[$column] = $data[$column];
        }

        return $values;
    }

    private function requireTransaction(): void
    {
        if (!$this->pdo->inTransaction()) {
            throw new LogicException('Medical record changes require a transaction.');
        }
    }
}
