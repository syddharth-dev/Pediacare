<?php

declare(strict_types=1);

use Pediacare\Controllers\AuthController;
use Pediacare\Core\ErrorPage;
use Pediacare\Core\Request;
use Pediacare\Core\Response;
use Pediacare\Core\View;
use Pediacare\Repositories\AppointmentRepository;
use Pediacare\Repositories\AuditRepository;
use Pediacare\Repositories\ChildRepository;
use Pediacare\Repositories\DoctorHomeRepository;
use Pediacare\Repositories\ImmunizationRepository;
use Pediacare\Repositories\VaccineScheduleRepository;
use Pediacare\Repositories\WorkspaceRepository;
use Pediacare\Services\ImmunizationService;
use Pediacare\Services\WorkspaceService;
use Pediacare\Support\AuditLogger;
use Pediacare\Support\Navigation;
use Pediacare\Support\Permissions;
use Pediacare\Validation\ImmunizationValidator;
use PHPUnit\Framework\TestCase;

/** Spec 003 §3.1–§3.2: workspace figures, shared menu, home route, error page and motion. */
final class WorkspaceAndScreenFixesTest extends TestCase
{
    private function service(WorkspaceRepository $workspace, DoctorHomeRepository $home, AppointmentRepository $appointments,
        ?VaccineScheduleRepository $schedule = null): WorkspaceService
    {
        $immunizations = new ImmunizationService($this->createMock(PDO::class), $this->createMock(ChildRepository::class),
            $schedule ?? $this->createMock(VaccineScheduleRepository::class), $this->createMock(ImmunizationRepository::class),
            new ImmunizationValidator(), new AuditLogger($this->createMock(AuditRepository::class)));

        return new WorkspaceService($workspace, $home, $appointments, $immunizations);
    }

    public function test_AC26_staff_workspace_shows_live_analytics_and_attention_lists(): void
    {
        $workspace = $this->createMock(WorkspaceRepository::class);
        $workspace->method('activeChildren')->willReturn(190);
        $workspace->expects(self::once())->method('registeredSince')->with('2026-12-01')->willReturn(1);
        $workspace->method('latestWeightForAge')->willReturn(['Normal' => 161, 'Underweight' => 2, 'Severely underweight' => 1,
            'High weight-for-age' => 6, '' => 20]);
        $workspace->method('measurementsSince')->willReturn(171);
        $workspace->expects(self::once())->method('appointmentsByStatusOn')->with('2026-12-16')
            ->willReturn(['SCHEDULED' => 5, 'NO_SHOW' => 1]);
        $home = $this->createMock(DoctorHomeRepository::class);
        $home->expects(self::once())->method('underweightChildren')->with(WorkspaceService::ATTENTION_LIMIT)->willReturn([
            ['id' => 4, 'child_name' => 'FAKE Child', 'record_no' => 'PC-2026-00004', 'wfa_status' => 'Severely underweight',
                'wfa_z' => '-3.30', 'measured_at' => '2026-12-01'],
        ]);
        $appointments = $this->createMock(AppointmentRepository::class);
        $appointments->expects(self::once())->method('page')
            ->with(['date' => '2026-12-16', 'doctor_id' => '', 'status' => 'SCHEDULED'], WorkspaceService::APPOINTMENT_LIMIT, 0)
            ->willReturn([['id' => 1, 'child_id' => 4]]);

        $summary = $this->service($workspace, $home, $appointments)->summary('STAFF', new DateTimeImmutable('2026-12-16 09:30'));

        self::assertSame('Good morning', $summary['greeting']);
        self::assertSame('Wednesday, 16 December 2026', $summary['date']);
        self::assertSame(['total' => 190, 'newThisMonth' => 1], $summary['children']);
        self::assertSame(190, $summary['growth']['total']);
        self::assertSame(['normal' => 161, 'high-weight-for-age' => 6, 'underweight' => 2, 'severely-underweight' => 1, 'none' => 20],
            array_column($summary['growth']['segments'], 'count', 'key'));
        self::assertSame(['overdue' => 0, 'total' => 190], $summary['vaccines']);
        self::assertSame(6, $summary['appointmentsToday']['total']);
        self::assertSame(['scheduled' => 5, 'completed' => 0, 'no_show' => 1, 'cancelled' => 0],
            array_column($summary['appointmentsToday']['statuses'], 'count', 'key'));
        self::assertSame(5, $summary['appointmentsTotal']);
        self::assertTrue($summary['underweight'][0]['alert']->severe);
    }

    public function test_AC26_viewer_workspace_has_only_aggregate_numbers_and_no_child_records(): void
    {
        $workspace = $this->createMock(WorkspaceRepository::class);
        $workspace->method('activeChildren')->willReturn(190);
        $workspace->method('registeredSince')->willReturn(0);
        $workspace->method('latestWeightForAge')->willReturn(['Normal' => 170, '' => 20]);
        $workspace->expects(self::once())->method('measurementsSince')->with('2026-12-01')->willReturn(171);
        $workspace->expects(self::never())->method('appointmentsByStatusOn');
        $home = $this->createMock(DoctorHomeRepository::class);
        $home->expects(self::never())->method('underweightChildren');
        $appointments = $this->createMock(AppointmentRepository::class);
        $appointments->expects(self::never())->method('page');
        $schedule = $this->createMock(VaccineScheduleRepository::class);
        $schedule->expects(self::never())->method('all');

        $summary = $this->service($workspace, $home, $appointments, $schedule)->summary('VIEWER', new DateTimeImmutable('2026-12-16 19:00'));

        self::assertSame('Good evening', $summary['greeting']);
        self::assertFalse($summary['canOpenRecords']);
        self::assertNull($summary['vaccines']);
        self::assertNull($summary['appointmentsToday']);
        self::assertSame([], $summary['underweight']);

        $html = (new View(dirname(__DIR__, 2) . '/views'))->render('auth/login', [
            'title' => 'Workspace', 'userName' => 'FAKE Viewer', 'signedIn' => true, 'csrfToken' => 'FAKE_TOKEN',
            'error' => null, 'navigation' => Navigation::for('VIEWER', '/login'), 'workspace' => $summary,
            'account' => ['name' => 'FAKE Viewer', 'role' => 'Viewer'], 'layoutCsrfToken' => 'FAKE_TOKEN',
        ]);
        self::assertStringContainsString('Good evening, FAKE Viewer.', $html);
        self::assertStringContainsString('data-count="171"', $html);
        self::assertStringContainsString('Normal weight', $html);
        self::assertStringContainsString('20 children have not been weighed yet.', $html);
        self::assertDoesNotMatchRegularExpression('#href="/children#', $html);
        self::assertStringNotContainsString('Most underweight', $html);
        self::assertStringContainsString('<p class="account-role">Viewer</p>', $html);
        self::assertStringContainsString('action="/logout"', $html);
    }

    public function test_AC27_every_role_gets_one_menu_with_only_pages_it_can_open(): void
    {
        $routes = require dirname(__DIR__, 2) . '/src/routes.php';
        $getRoles = [];
        foreach ($routes as $route) {
            if ($route['method'] === 'GET') {
                $getRoles[$route['path']] = $route['roles'] ?? null;
            }
        }
        foreach (['ADMIN', 'STAFF', 'BHW', 'DOCTOR', 'VIEWER'] as $role) {
            $menu = Navigation::for($role, '/children');
            self::assertSame('/login', $menu[0]['href']);
            foreach ($menu as $item) {
                self::assertArrayHasKey($item['href'], $getRoles);
                if ($getRoles[$item['href']] !== null) {
                    self::assertContains($role, $getRoles[$item['href']], $role . ' sees ' . $item['href']);
                }
                self::assertSame($item['href'] === '/children', $item['current']);
            }
        }
        self::assertSame(['/login', '/reports/nutrition', '/reports/immunization'], array_column(Navigation::for('VIEWER'), 'href'));
        self::assertNotContains('/children/new', array_column(Navigation::for('DOCTOR'), 'href'));
        self::assertTrue(Permissions::allows('BHW', 'children.create'));
        self::assertContains('/children/new', array_column(Navigation::for('BHW'), 'href'));
    }

    public function test_AC27_bare_address_opens_the_workspace(): void
    {
        // home() uses no collaborators, and AuthService is final, so skip the constructor.
        $controller = (new ReflectionClass(AuthController::class))->newInstanceWithoutConstructor();
        $response = $controller->home(new Request('GET', '/'));
        self::assertSame(303, $response->status);
        self::assertSame('/login', $response->headers['Location']);
    }

    public function test_AC27_short_error_answers_become_a_styled_page_with_a_way_back(): void
    {
        $view = new View(dirname(__DIR__, 2) . '/views');
        $page = ErrorPage::wrap(new Response('Child <b>record</b> not found.', 404, ['Content-Type' => 'text/plain; charset=UTF-8']), $view);
        self::assertSame(404, $page->status);
        self::assertSame('text/html; charset=UTF-8', $page->headers['Content-Type']);
        self::assertStringContainsString('<h1 id="error-title">Page not found</h1>', $page->body);
        self::assertStringContainsString('Child &lt;b&gt;record&lt;/b&gt; not found.', $page->body);
        self::assertStringContainsString('href="/login">Go to workspace</a>', $page->body);

        $router = ErrorPage::wrap(new Response('Page not found.', 404, ['Content-Type' => 'text/plain; charset=UTF-8']), $view);
        self::assertStringContainsString('The address may be mistyped', $router->body);
        $forbidden = ErrorPage::wrap(new Response('You do not have permission to access this page.', 403,
            ['Content-Type' => 'text/plain; charset=UTF-8']), $view);
        self::assertStringContainsString('You can’t open this page', $forbidden->body);

        foreach ([
            new Response('<!doctype html><p>Form error</p>', 422),
            new Response('ok', 200, ['Content-Type' => 'text/plain; charset=UTF-8']),
            new Response('', 303, ['Location' => '/login']),
            new Response('Server error', 500, ['Content-Type' => 'text/plain; charset=UTF-8']),
        ] as $unchanged) {
            self::assertSame($unchanged, ErrorPage::wrap($unchanged, $view));
        }
    }

    public function test_AC28_motion_only_runs_when_reduced_motion_is_not_requested(): void
    {
        $root = dirname(__DIR__, 2);
        $css = (string) file_get_contents($root . '/public/assets/css/app.css');
        $outside = preg_replace('/@media[^{]*prefers-reduced-motion:\s*no-preference[^{]*\{(?:[^{}]|\{[^{}]*\}|\{(?:[^{}]|\{[^{}]*\})*\})*\}/', '', $css);
        self::assertDoesNotMatchRegularExpression('/animation\s*:|@keyframes/', (string) $outside);
        self::assertStringContainsString('@keyframes pc-rise', $css);
        $js = (string) file_get_contents($root . '/public/assets/js/workspace.js');
        self::assertStringContainsString("matchMedia('(prefers-reduced-motion: no-preference)')", $js);
    }
}
