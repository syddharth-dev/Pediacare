<?php

declare(strict_types=1);

namespace Pediacare\Repositories;

use PDO;

/** Spec 003 §3.1: counts for the workspace page. Archived children are never counted. */
class WorkspaceRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function activeChildren(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM children WHERE archived_at IS NULL')->fetchColumn();
    }

    public function registeredSince(string $date): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM children WHERE archived_at IS NULL AND created_at >= :since');
        $statement->execute(['since' => $date . ' 00:00:00']);

        return (int) $statement->fetchColumn();
    }

    public function measurementsSince(string $date): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM measurements m JOIN children c ON c.id = m.child_id
            WHERE c.archived_at IS NULL AND m.measured_at >= :since');
        $statement->execute(['since' => $date]);

        return (int) $statement->fetchColumn();
    }

    /** Same "latest measurement" rule as DoctorHomeRepository::underweightChildren (spec 002 §4.4). */
    public function underweightCount(): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM measurements m JOIN children c ON c.id = m.child_id
            WHERE m.wfa_status IN ('Underweight', 'Severely underweight') AND c.archived_at IS NULL
            AND NOT EXISTS (SELECT 1 FROM measurements newer WHERE newer.child_id = m.child_id
                AND (newer.measured_at > m.measured_at OR (newer.measured_at = m.measured_at AND newer.id > m.id)))")
            ->fetchColumn();
    }
    /**
     * Active children by the weight-for-age status of their latest measurement (same "latest" rule as
     * underweightCount). Children never measured are counted under the key ''.
     *
     * @return array<string, int>
     */
    public function latestWeightForAge(): array
    {
        $rows = $this->pdo->query("SELECT COALESCE(m.wfa_status, '') AS status, COUNT(*) AS total
            FROM children c LEFT JOIN measurements m ON m.child_id = c.id
                AND NOT EXISTS (SELECT 1 FROM measurements newer WHERE newer.child_id = m.child_id
                    AND (newer.measured_at > m.measured_at OR (newer.measured_at = m.measured_at AND newer.id > m.id)))
            WHERE c.archived_at IS NULL GROUP BY COALESCE(m.wfa_status, '')")->fetchAll();
        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['status']] = (int) $row['total'];
        }

        return $counts;
    }

    /** @return array<string, int> appointments on one day for active children, by status */
    public function appointmentsByStatusOn(string $date): array
    {
        $statement = $this->pdo->prepare('SELECT a.status, COUNT(*) AS total FROM appointments a JOIN children c ON c.id = a.child_id
            WHERE c.archived_at IS NULL AND a.scheduled_at >= :day_start AND a.scheduled_at < :day_end GROUP BY a.status');
        $statement->execute(['day_start' => $date . ' 00:00:00',
            'day_end' => date('Y-m-d', (int) strtotime($date . ' +1 day')) . ' 00:00:00']);
        $counts = [];
        foreach ($statement->fetchAll() as $row) {
            $counts[(string) $row['status']] = (int) $row['total'];
        }

        return $counts;
    }
}
