<?php

declare(strict_types=1);

namespace Pediacare\Support;

/**
 * One sidebar menu for every page (spec 003 §3), filtered by the role's permissions
 * so a link is only shown when its page would open.
 */
final class Navigation
{
    /** @var list<array{label: string, href: string, permission: string}> */
    private const ITEMS = [
        ['label' => 'Workspace', 'href' => '/login', 'permission' => 'session.logout'],
        ['label' => 'Doctor home', 'href' => '/doctor', 'permission' => 'doctor.home'],
        ['label' => 'Children', 'href' => '/children', 'permission' => 'children.read'],
        ['label' => 'Register child', 'href' => '/children/new', 'permission' => 'children.create'],
        ['label' => 'Appointments', 'href' => '/appointments', 'permission' => 'appointments.read'],
        ['label' => 'Referral list', 'href' => '/reports/referrals', 'permission' => 'referrals.read'],
        ['label' => 'Vaccine defaulters', 'href' => '/immunizations/defaulters', 'permission' => 'children.read'],
        ['label' => 'Malnutrition list', 'href' => '/reports/malnutrition', 'permission' => 'children.read'],
        ['label' => 'Nutritional summary', 'href' => '/reports/nutrition', 'permission' => 'reports.aggregate'],
        ['label' => 'Immunization summary', 'href' => '/reports/immunization', 'permission' => 'reports.aggregate'],
        ['label' => 'Manage users', 'href' => '/admin/users', 'permission' => 'users.manage'],
        ['label' => 'Manage puroks', 'href' => '/admin/puroks', 'permission' => 'puroks.manage'],
        ['label' => 'Vaccine schedule', 'href' => '/admin/schedule', 'permission' => 'schedule.manage'],
        ['label' => 'Audit log', 'href' => '/admin/audit', 'permission' => 'audit.read'],
    ];

    /** @return list<array{label: string, href: string, current: bool}> */
    public static function for(string $role, string $current = ''): array
    {
        $items = [];
        foreach (self::ITEMS as $item) {
            if (Permissions::allows($role, $item['permission'])) {
                $items[] = ['label' => $item['label'], 'href' => $item['href'], 'current' => $item['href'] === $current];
            }
        }

        return $items;
    }
}
