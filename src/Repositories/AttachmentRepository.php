<?php

declare(strict_types=1);

namespace Pediacare\Repositories;

use LogicException;
use PDO;

class AttachmentRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> */
    public function forChild(int $childId): array
    {
        $statement = $this->pdo->prepare('SELECT a.id, a.child_id, a.title, a.document_date, a.original_name,
            a.mime_type, a.size_bytes, a.created_at, u.name AS uploaded_by_name FROM attachments a
            JOIN users u ON u.id = a.uploaded_by WHERE a.child_id = :child_id AND a.archived_at IS NULL
            ORDER BY COALESCE(a.document_date, DATE(a.created_at)) DESC, a.id DESC');
        $statement->execute(['child_id' => $childId]);

        return $statement->fetchAll();
    }

    public function find(int $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM attachments WHERE id = :id');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    public function lock(int $id): ?array
    {
        $this->requireTransaction();
        $statement = $this->pdo->prepare('SELECT * FROM attachments WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    public function insert(array $data): int
    {
        $this->requireTransaction();
        $statement = $this->pdo->prepare('INSERT INTO attachments (child_id, title, document_date, original_name,
            stored_name, mime_type, size_bytes, uploaded_by) VALUES (:child_id, :title, :document_date,
            :original_name, :stored_name, :mime_type, :size_bytes, :uploaded_by)');
        $statement->execute($data);

        return (int) $this->pdo->lastInsertId();
    }

    public function archive(int $id, string $archivedAt): void
    {
        $this->requireTransaction();
        $statement = $this->pdo->prepare('UPDATE attachments SET archived_at = :archived_at
            WHERE id = :id AND archived_at IS NULL');
        $statement->execute(['archived_at' => $archivedAt, 'id' => $id]);
    }

    private function requireTransaction(): void
    {
        if (!$this->pdo->inTransaction()) {
            throw new LogicException('Attachment changes require a transaction.');
        }
    }
}
