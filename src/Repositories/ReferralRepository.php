<?php

declare(strict_types=1);

namespace Pediacare\Repositories;

use PDO;

class ReferralRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function count(array $filters): int
    {
        [$where, $parameters] = $this->where($filters);
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM visits v JOIN children c ON c.id = v.child_id' . $where);
        $statement->execute($parameters);

        return (int) $statement->fetchColumn();
    }

    public function page(array $filters, int $limit, int $offset): array
    {
        [$where, $parameters] = $this->where($filters);
        $statement = $this->pdo->prepare("SELECT v.id, v.child_id, v.visit_date, v.reason, v.referred_to, u.name AS referred_by,
            c.record_no, c.archived_at, p.name AS purok_name,
            CONCAT_WS(' ', c.first_name, NULLIF(c.middle_name, ''), c.last_name, NULLIF(c.suffix, '')) AS child_name
            FROM visits v JOIN children c ON c.id = v.child_id JOIN puroks p ON p.id = c.purok_id
            JOIN users u ON u.id = v.attended_by" . $where . ' ORDER BY v.visit_date DESC, v.id DESC LIMIT :limit OFFSET :offset');
        foreach ($parameters as $name => $value) {
            $statement->bindValue($name, $value);
        }
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->bindValue('offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    /** AC-22: visits with referral = yes in the date range; archived children only when asked (AC-12). */
    private function where(array $filters): array
    {
        $where = ' WHERE v.referred = 1 AND v.visit_date BETWEEN :from_date AND :to_date';
        $parameters = ['from_date' => $filters['from'], 'to_date' => $filters['to']];
        if ($filters['include_archived'] !== '1') {
            $where .= ' AND c.archived_at IS NULL';
        }
        if ($filters['purok_id'] !== '') {
            $where .= ' AND c.purok_id = :purok_id';
            $parameters['purok_id'] = (int) $filters['purok_id'];
        }
        if ($filters['referred_to'] !== '') {
            // Escape LIKE wildcards so the text is matched literally.
            $where .= " AND v.referred_to LIKE :referred_to ESCAPE '!'";
            $parameters['referred_to'] = '%' . strtr($filters['referred_to'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        }

        return [$where, $parameters];
    }
}
