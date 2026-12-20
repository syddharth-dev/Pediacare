<?php

declare(strict_types=1);

namespace Pediacare\Services;

use DateTimeImmutable;
use InvalidArgumentException;
use LogicException;
use OutOfBoundsException;
use PDO;
use Pediacare\Domain\Enums\AuditAction;
use Pediacare\Repositories\AttachmentRepository;
use Pediacare\Repositories\ChildRepository;
use Pediacare\Support\AttachmentStorage;
use Pediacare\Support\AuditLogger;
use Pediacare\Validation\AttachmentValidator;
use Throwable;

/** Spec 002 §4.3 attachments; plan §4.2. */
final class AttachmentService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly ChildRepository $children,
        private readonly AttachmentRepository $attachments,
        private readonly AttachmentStorage $storage,
        private readonly AttachmentValidator $validator,
        private readonly AuditLogger $audit
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function forChild(int $childId): array
    {
        return $this->attachments->forChild($childId);
    }

    public function upload(string $childId, array $input, mixed $file, int $actor, ?DateTimeImmutable $today = null): int
    {
        if (!$this->isId($childId)) {
            throw new OutOfBoundsException('Child record not found.');
        }
        if ($actor < 1) {
            throw new InvalidArgumentException('Sign in again before saving.');
        }
        $data = $this->validator->validate($input, $file, $today);
        if ($this->pdo->inTransaction()) {
            throw new LogicException('Attachment upload must own its transaction.');
        }
        $stored = $this->storage->store($data['tmp_name']);
        $this->pdo->beginTransaction();
        try {
            $child = $this->children->lockById((int) $childId) ?? throw new OutOfBoundsException('Child record not found.');
            if ($child['archived_at'] !== null) {
                throw new InvalidArgumentException('Restore this child record before adding attachments.');
            }
            if ($data['document_date'] !== null && $data['document_date'] < $child['date_of_birth']) {
                throw new InvalidArgumentException('Document date must be on or after the child’s date of birth.');
            }
            $row = ['child_id' => (int) $childId, 'title' => $data['title'], 'document_date' => $data['document_date'],
                'original_name' => $data['original_name'], 'stored_name' => $stored, 'mime_type' => $data['mime_type'],
                'size_bytes' => $data['size_bytes'], 'uploaded_by' => $actor];
            $id = $this->attachments->insert($row);
            $this->audit->log($actor, AuditAction::CREATE, 'attachments', $id, [], $row);
            $this->pdo->commit();

            return $id;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            // Never keep a file that has no saved, audited database record.
            $this->storage->delete($stored);
            throw $error;
        }
    }

    /** @return array{attachment: array<string, mixed>, bytes: string} */
    public function download(string $childId, string $attachmentId): array
    {
        $row = $this->isId($childId) && $this->isId($attachmentId) ? $this->attachments->find((int) $attachmentId) : null;
        if ($row === null || (int) $row['child_id'] !== (int) $childId || $row['archived_at'] !== null) {
            throw new OutOfBoundsException('Attachment not found.');
        }

        return ['attachment' => $row, 'bytes' => $this->storage->read($row['stored_name'])];
    }

    public function archive(string $childId, string $attachmentId, int $actor, ?DateTimeImmutable $now = null): void
    {
        if (!$this->isId($childId) || !$this->isId($attachmentId)) {
            throw new OutOfBoundsException('Attachment not found.');
        }
        if ($actor < 1) {
            throw new InvalidArgumentException('Sign in again before saving.');
        }
        if ($this->pdo->inTransaction()) {
            throw new LogicException('Attachment archive must own its transaction.');
        }
        $archivedAt = ($now ?? new DateTimeImmutable())->format('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try {
            $child = $this->children->lockById((int) $childId) ?? throw new OutOfBoundsException('Attachment not found.');
            if ($child['archived_at'] !== null) {
                throw new InvalidArgumentException('Restore this child record before changing attachments.');
            }
            $row = $this->attachments->lock((int) $attachmentId);
            if ($row === null || (int) $row['child_id'] !== (int) $childId || $row['archived_at'] !== null) {
                throw new OutOfBoundsException('Attachment not found.');
            }
            // The file is kept: archiving hides the attachment but keeps the health record.
            $this->attachments->archive((int) $attachmentId, $archivedAt);
            $this->audit->log($actor, AuditAction::ARCHIVE, 'attachments', (int) $attachmentId,
                ['archived_at' => null], ['archived_at' => $archivedAt]);
            $this->pdo->commit();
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
