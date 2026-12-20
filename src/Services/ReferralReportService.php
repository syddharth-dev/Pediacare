<?php

declare(strict_types=1);

namespace Pediacare\Services;

use InvalidArgumentException;
use Pediacare\Repositories\ReferralRepository;
use Pediacare\Support\Permissions;
use Pediacare\Validation\ReferralFilterValidator;

/** Spec 002 §4.5 (AC-22). */
final class ReferralReportService
{
    private const PAGE_SIZE = 25;

    public function __construct(
        private readonly ReferralRepository $referrals,
        private readonly ReferralFilterValidator $validator
    ) {
    }

    /** @param bool $all every matching row, for CSV and print (AC-13) */
    public function list(array $input, string $role, bool $all = false): array
    {
        if (!Permissions::allows($role, 'referrals.read')) {
            throw new InvalidArgumentException('Referral list access is not allowed.');
        }
        $filters = $this->validator->validate($input);
        $total = $this->referrals->count($filters);
        $limit = $all ? max(1, $total) : self::PAGE_SIZE;
        $pages = max(1, (int) ceil($total / $limit));
        $page = min((int) $filters['page'], $pages);
        $filters['page'] = (string) $page;
        $offset = ($page - 1) * $limit;
        $rows = $this->referrals->page($filters, $limit, $offset);

        return ['referrals' => $rows, 'filters' => $filters, 'total' => $total, 'page' => $page, 'pages' => $pages,
            'from' => $total === 0 ? 0 : $offset + 1, 'to' => $offset + count($rows)];
    }
}
