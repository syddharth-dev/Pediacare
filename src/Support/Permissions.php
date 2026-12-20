<?php

declare(strict_types=1);

namespace Pediacare\Support;

final class Permissions
{
    // Spec 001 §3 and spec 002 §3–§4: permissions are explicit; unlisted actions and roles are denied.
    private const MATRIX = [
        'session.logout' => ['ADMIN', 'STAFF', 'BHW', 'VIEWER', 'DOCTOR'],
        'children.read' => ['ADMIN', 'STAFF', 'BHW', 'DOCTOR'],
        'children.create' => ['ADMIN', 'STAFF', 'BHW'],
        'children.update' => ['ADMIN', 'STAFF'],
        'children.archive' => ['ADMIN', 'STAFF'],
        'children.restore' => ['ADMIN', 'STAFF'],
        'measurements.create' => ['ADMIN', 'STAFF', 'BHW'],
        'measurements.update' => ['ADMIN', 'STAFF'],
        'immunizations.create' => ['ADMIN', 'STAFF'],
        'immunizations.update' => ['ADMIN', 'STAFF'],
        'visits.create' => ['ADMIN', 'STAFF', 'BHW', 'DOCTOR'],
        'visits.update' => ['ADMIN', 'STAFF', 'DOCTOR'],
        'medical.read' => ['ADMIN', 'STAFF', 'BHW', 'DOCTOR'],
        'medical.manage' => ['ADMIN', 'STAFF', 'DOCTOR'],
        'appointments.read' => ['ADMIN', 'STAFF', 'BHW', 'DOCTOR'],
        'appointments.book' => ['ADMIN', 'STAFF', 'BHW', 'DOCTOR'],
        'appointments.status' => ['ADMIN', 'STAFF', 'DOCTOR'],
        'referrals.read' => ['ADMIN', 'STAFF', 'DOCTOR'],
        'doctor.home' => ['DOCTOR'],
        'reports.aggregate' => ['ADMIN', 'STAFF', 'VIEWER', 'DOCTOR'],
        'users.manage' => ['ADMIN'],
        'puroks.manage' => ['ADMIN'],
        'schedule.manage' => ['ADMIN'],
        'audit.read' => ['ADMIN'],
    ];

    /** @return list<string> */
    public static function roles(string $permission): array
    {
        return self::MATRIX[$permission] ?? [];
    }

    public static function allows(string $role, string $permission): bool
    {
        return in_array($role, self::roles($permission), true);
    }

    /** Plain role name for people (spec 003 §3.3 sidebar account). */
    public static function label(string $role): string
    {
        return ['ADMIN' => 'Admin', 'STAFF' => 'Health Staff', 'BHW' => 'Barangay Health Worker',
            'DOCTOR' => 'Doctor', 'VIEWER' => 'Viewer'][$role] ?? 'Staff';
    }
}
