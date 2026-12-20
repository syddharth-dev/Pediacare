<?php

declare(strict_types=1);

use Pediacare\Controllers\AuthController;
use Pediacare\Core\Csrf;
use Pediacare\Core\Request;
use Pediacare\Core\Session;
use Pediacare\Core\View;
use Pediacare\Repositories\AppointmentRepository;
use Pediacare\Repositories\AuditRepository;
use Pediacare\Repositories\ChildRepository;
use Pediacare\Repositories\DoctorHomeRepository;
use Pediacare\Repositories\LoginAttemptRepository;
use Pediacare\Repositories\UserRepository;
use Pediacare\Services\AppointmentService;
use Pediacare\Services\AuthService;
use Pediacare\Services\DoctorHomeService;
use Pediacare\Support\AuditLogger;
use Pediacare\Validation\AppointmentValidator;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class DoctorHomeTest extends TestCase
{
    public function test_AC16_AC21_doctor_home_shows_own_appointments_today_underweight_children_and_own_referrals(): void
    {
        $appointments = $this->createMock(AppointmentRepository::class);
        $appointments->expects(self::once())->method('scheduledForDoctorOn')->with(30, '2026-12-15')
            ->willReturn([['id' => 1, 'doctor_id' => 30, 'scheduled_at' => '2026-12-15 08:00:00']]);
        $home = $this->createMock(DoctorHomeRepository::class);
        $home->expects(self::once())->method('underweightChildren')->with(DoctorHomeService::UNDERWEIGHT_LIMIT)->willReturn([
            ['id' => 4, 'wfa_status' => 'Severely underweight', 'wfa_z' => '-3.30', 'measured_at' => '2026-12-01'],
            ['id' => 5, 'wfa_status' => 'Underweight', 'wfa_z' => '-2.10', 'measured_at' => '2026-12-02'],
        ]);
        $home->expects(self::once())->method('referralsBy')->with(30, DoctorHomeService::REFERRAL_LIMIT)->willReturn([['id' => 9]]);
        $service = new DoctorHomeService(new AppointmentService($this->createMock(PDO::class), $this->createMock(ChildRepository::class),
            $appointments, new AppointmentValidator(), new AuditLogger($this->createMock(AuditRepository::class))), $home);

        $result = $service->forDoctor(30, new DateTimeImmutable('2026-12-15'));
        self::assertSame('2026-12-15', $result['today']);
        self::assertSame([1], array_column($result['appointments'], 'id'));
        self::assertSame([true, false], array_map(static fn (array $row): bool => $row['alert']->severe, $result['underweight']));
        self::assertSame([9], array_column($result['referrals'], 'id'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_AC16_a_doctor_lands_on_the_doctor_home_after_login(): void
    {
        session_save_path(sys_get_temp_dir());
        $session = new Session();
        $session->start(false);
        $users = $this->createMock(UserRepository::class);
        $users->method('findByEmail')->willReturn(['id' => 30, 'active' => 1,
            'password_hash' => password_hash('FAKE_password', PASSWORD_BCRYPT, ['cost' => 4])]);
        $users->method('findById')->willReturn(['id' => 30, 'active' => 1, 'name' => 'FAKE Doctor', 'role' => 'DOCTOR']);
        $attempts = $this->createMock(LoginAttemptRepository::class);
        $attempts->method('failures')->willReturn(['email' => 0, 'ip' => 0]);
        $controller = new AuthController(new AuthService($users, $attempts, $session), new Csrf($_SESSION),
            new View(dirname(__DIR__, 2) . '/views'));
        $response = $controller->login(new Request('POST', '/login', [], ['email' => 'fake@example.invalid', 'password' => 'FAKE_password']));
        self::assertSame(303, $response->status);
        self::assertSame('/doctor', $response->headers['Location']);
        $workspace = $controller->form(new Request('GET', '/login'));
        self::assertStringContainsString('href="/doctor"', $workspace->body);
        self::assertStringContainsString('href="/appointments"', $workspace->body);
        self::assertStringNotContainsString('href="/children/new"', $workspace->body, 'Doctors cannot register children.');
        session_destroy();
    }
}
