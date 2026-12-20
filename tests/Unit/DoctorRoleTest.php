<?php

declare(strict_types=1);

use Pediacare\Repositories\UserRepository;
use Pediacare\Services\UserService;
use Pediacare\Support\Permissions;
use Pediacare\Validation\UserValidator;
use PHPUnit\Framework\TestCase;

final class DoctorRoleTest extends TestCase
{
    public function test_AC15_doctor_reads_children_records_visits_and_views_reports(): void
    {
        foreach (['session.logout', 'children.read', 'visits.create', 'visits.update', 'medical.read',
            'medical.manage', 'appointments.read', 'appointments.book', 'appointments.status',
            'referrals.read', 'doctor.home', 'reports.aggregate'] as $permission) {
            self::assertTrue(Permissions::allows('DOCTOR', $permission), $permission);
        }
    }

    public function test_AC15_doctor_cannot_archive_or_administer(): void
    {
        foreach (['children.create', 'children.update', 'children.archive', 'children.restore',
            'measurements.create', 'measurements.update', 'immunizations.create', 'immunizations.update',
            'users.manage', 'puroks.manage', 'schedule.manage', 'audit.read'] as $permission) {
            self::assertFalse(Permissions::allows('DOCTOR', $permission), $permission);
        }
    }

    public function test_AC15_doctor_home_is_only_for_doctors(): void
    {
        self::assertSame(['DOCTOR'], Permissions::roles('doctor.home'));
    }

    public function test_AC15_admin_can_assign_the_doctor_role(): void
    {
        $users = $this->createMock(UserRepository::class);
        $users->expects(self::once())->method('insert')->with(
            'FAKE Doctor', 'fake.doctor@example.invalid', self::isType('string'), 'DOCTOR'
        );
        (new UserService($users, new UserValidator()))->create([
            'name' => 'FAKE Doctor', 'email' => 'fake.doctor@example.invalid',
            'password' => 'FAKE_password_123', 'role' => 'DOCTOR',
        ]);
    }
}
