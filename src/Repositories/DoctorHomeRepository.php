<?php

declare(strict_types=1);

namespace Pediacare\Repositories;

use PDO;

class DoctorHomeRepository
{
    private const CHILD_NAME = "CONCAT_WS(' ', c.first_name, NULLIF(c.middle_name, ''), c.last_name, NULLIF(c.suffix, ''))";

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Spec 002 §4.4: active children whose latest measurement (latest date, then highest ID) is
     * Underweight or Severely underweight under the saved WHO weight-for-age classification.
     */
    public function underweightChildren(int $limit): array
    {
        $statement = $this->pdo->prepare('SELECT c.id, c.record_no, ' . self::CHILD_NAME . " AS child_name,
            m.measured_at, m.wfa_z, m.wfa_status
            FROM measurements m JOIN children c ON c.id = m.child_id
            WHERE m.wfa_status IN ('Underweight', 'Severely underweight') AND c.archived_at IS NULL
            AND NOT EXISTS (SELECT 1 FROM measurements newer WHERE newer.child_id = m.child_id
                AND (newer.measured_at > m.measured_at OR (newer.measured_at = m.measured_at AND newer.id > m.id)))
            ORDER BY FIELD(m.wfa_status, 'Severely underweight', 'Underweight'), m.wfa_z, c.id LIMIT :limit");
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    /** One user's visits with a referral, newest first, for active children. */
    public function referralsBy(int $userId, int $limit): array
    {
        $statement = $this->pdo->prepare('SELECT v.id, v.child_id, v.visit_date, v.reason, v.referred_to, c.record_no, '
            . self::CHILD_NAME . ' AS child_name FROM visits v JOIN children c ON c.id = v.child_id
            WHERE v.attended_by = :user_id AND v.referred = 1 AND c.archived_at IS NULL
            ORDER BY v.visit_date DESC, v.id DESC LIMIT :limit');
        $statement->bindValue('user_id', $userId, PDO::PARAM_INT);
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }
}
