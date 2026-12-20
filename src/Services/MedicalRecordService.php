<?php

declare(strict_types=1);

namespace Pediacare\Services;

use DateTimeImmutable;
use InvalidArgumentException;
use LogicException;
use OutOfBoundsException;
use PDO;
use Pediacare\Domain\Enums\AuditAction;
use Pediacare\Repositories\ChildRepository;
use Pediacare\Repositories\MedicalRecordRepository;
use Pediacare\Support\AuditLogger;
use Pediacare\Validation\MedicalRecordValidator;
use Throwable;

/** Spec 002 §4.3: medical background entries, archived not deleted, audited in the same transaction (AC-18). */
final class MedicalRecordService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly ChildRepository $children,
        private readonly MedicalRecordRepository $records,
        private readonly MedicalRecordValidator $validator,
        private readonly AuditLogger $audit
    ) {
    }

    /** @return array<string, list<array<string, mixed>>> active entries keyed by type */
    public function forChild(int $childId): array
    {
        $result = [];
        foreach (array_keys(MedicalRecordValidator::TYPES) as $type) {
            $result[$type] = $this->records->forChild($type, $childId);
        }

        return $result;
    }

    /** @return list<array<string, mixed>> */
    public function severeAllergies(int $childId): array
    {
        return $this->records->severeAllergies($childId);
    }

    /** An active entry that belongs to the child, or null. */
    public function entry(string $type, string $childId, string $entryId): ?array
    {
        if (!MedicalRecordValidator::isType($type) || !$this->isId($childId) || !$this->isId($entryId)) {
            return null;
        }
        $row = $this->records->find($type, (int) $entryId);

        return $row === null || (int) $row['child_id'] !== (int) $childId || $row['archived_at'] !== null ? null : $row;
    }

    public function create(string $type, string $childId, array $input, int $actor, ?DateTimeImmutable $today = null): int
    {
        $this->checkRequest($type, $childId, $actor);
        $data = $this->validator->validate($type, $input, $today);

        return $this->transaction(function () use ($type, $childId, $data, $actor): int {
            $this->lockActiveChild((int) $childId, $type, $data);
            $id = $this->records->insert($type, (int) $childId, $data, $actor);
            $this->audit->log($actor, AuditAction::CREATE, $type, $id, [], $data + ['child_id' => (int) $childId]);

            return $id;
        });
    }

    public function update(string $type, string $childId, string $entryId, array $input, int $actor,
        ?DateTimeImmutable $today = null): void
    {
        $this->checkRequest($type, $childId, $actor);
        if (!$this->isId($entryId)) {
            throw new OutOfBoundsException('Medical record not found.');
        }
        $data = $this->validator->validate($type, $input, $today);
        $this->transaction(function () use ($type, $childId, $entryId, $data, $actor): void {
            $this->lockActiveChild((int) $childId, $type, $data);
            $before = $this->lockEntry($type, (int) $childId, (int) $entryId);
            $this->records->update($type, (int) $entryId, $data);
            $old = array_intersect_key($before, $data);
            $this->audit->log($actor, AuditAction::UPDATE, $type, (int) $entryId, $old, $data);
        });
    }

    public function archive(string $type, string $childId, string $entryId, int $actor, ?DateTimeImmutable $now = null): void
    {
        $this->checkRequest($type, $childId, $actor);
        if (!$this->isId($entryId)) {
            throw new OutOfBoundsException('Medical record not found.');
        }
        $archivedAt = ($now ?? new DateTimeImmutable())->format('Y-m-d H:i:s');
        $this->transaction(function () use ($type, $childId, $entryId, $actor, $archivedAt): void {
            $this->lockActiveChild((int) $childId, $type, []);
            $this->lockEntry($type, (int) $childId, (int) $entryId);
            $this->records->archive($type, (int) $entryId, $archivedAt);
            $this->audit->log($actor, AuditAction::ARCHIVE, $type, (int) $entryId,
                ['archived_at' => null], ['archived_at' => $archivedAt]);
        });
    }

    private function checkRequest(string $type, string $childId, int $actor): void
    {
        if (!MedicalRecordValidator::isType($type) || !$this->isId($childId)) {
            throw new OutOfBoundsException('Medical record not found.');
        }
        if ($actor < 1) {
            throw new InvalidArgumentException('Sign in again before saving.');
        }
    }

    private function lockActiveChild(int $childId, string $type, array $data): void
    {
        $child = $this->children->lockById($childId) ?? throw new OutOfBoundsException('Child record not found.');
        if ($child['archived_at'] !== null) {
            throw new InvalidArgumentException('Restore this child record before changing medical records.');
        }
        foreach (MedicalRecordValidator::dates($type, $data) as $date) {
            if ($date < $child['date_of_birth']) {
                throw new InvalidArgumentException('Dates must be on or after the child’s date of birth.');
            }
        }
    }

    private function lockEntry(string $type, int $childId, int $entryId): array
    {
        $row = $this->records->lock($type, $entryId);
        if ($row === null || (int) $row['child_id'] !== $childId || $row['archived_at'] !== null) {
            throw new OutOfBoundsException('Medical record not found.');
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
            throw new LogicException('Medical record changes must own their transaction.');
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
