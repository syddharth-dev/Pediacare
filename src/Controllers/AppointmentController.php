<?php

declare(strict_types=1);

namespace Pediacare\Controllers;

use Pediacare\Support\Navigation;
use DomainException;
use InvalidArgumentException;
use OutOfBoundsException;
use Pediacare\Core\Csrf;
use Pediacare\Core\Flash;
use Pediacare\Core\Request;
use Pediacare\Core\Response;
use Pediacare\Core\View;
use Pediacare\Domain\Enums\AppointmentStatus;
use Pediacare\Services\AppointmentService;
use Pediacare\Services\AuthService;
use Pediacare\Services\ChildService;
use Pediacare\Support\Permissions;

final class AppointmentController
{
    private const HEADERS = ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store'];

    public function __construct(
        private readonly AppointmentService $appointments,
        private readonly ChildService $children,
        private readonly AuthService $auth,
        private readonly Csrf $csrf,
        private readonly Flash $flash,
        private readonly View $view
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $this->auth->currentUser();
        $error = null;
        $results = null;
        try {
            $results = $this->appointments->list($request->query);
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        }
        $pageUrl = static fn (int $page): string => '/appointments?' . http_build_query(
            array_replace($results['filters'] ?? [], ['page' => $page]), '', '&', PHP_QUERY_RFC3986);
        $values = [];
        foreach (['date' => date('Y-m-d'), 'doctor_id' => '', 'status' => ''] as $key => $default) {
            $values[$key] = is_string($request->query[$key] ?? null) ? $request->query[$key] : $default;
        }

        return new Response($this->view->render('appointments/index', [
            'title' => 'Appointments', 'userName' => $user['name'] ?? null,
            'navigation' => Navigation::for($this->auth->currentUser()['role'] ?? '', '/appointments'), 'messages' => $this->flash->pull(),
            'results' => $results, 'values' => $values, 'error' => $error,
            'doctors' => $this->appointments->doctors(), 'statuses' => AppointmentStatus::labels(),
            'userId' => (int) ($user['id'] ?? 0), 'role' => $user['role'] ?? '',
            'canComplete' => Permissions::allows($user['role'] ?? '', 'visits.create'),
            'returnTo' => '/appointments?' . http_build_query($values, '', '&', PHP_QUERY_RFC3986),
            'previousUrl' => $results !== null && $results['page'] > 1 ? $pageUrl($results['page'] - 1) : null,
            'nextUrl' => $results !== null && $results['page'] < $results['pages'] ? $pageUrl($results['page'] + 1) : null,
            'csrfToken' => $this->csrf->token(),
        ]), $error === null ? 200 : 422, self::HEADERS);
    }

    public function create(Request $request, string $id): Response
    {
        $user = $this->auth->currentUser();
        $doctor = ($user['role'] ?? '') === 'DOCTOR' ? (string) $user['id'] : '';

        return $this->form($id, ['scheduled_date' => date('Y-m-d'), 'doctor_id' => $doctor]);
    }

    public function store(Request $request, string $id): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }
        try {
            $this->appointments->book($id, $request->post, (int) $user['id']);
        } catch (OutOfBoundsException) {
            return new Response('Child record not found.', 404, self::HEADERS);
        } catch (InvalidArgumentException $error) {
            return $this->form($id, $request->post, $error->getMessage());
        }
        $this->flash->add('Appointment booked.');

        return Response::redirect('/children/' . (int) $id . '?tab=appointments');
    }

    public function status(Request $request, string $id): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }
        try {
            $childId = $this->appointments->changeStatus($id, $request->post, (int) $user['id'], $user['role']);
        } catch (OutOfBoundsException) {
            return new Response('Appointment not found.', 404, self::HEADERS);
        } catch (DomainException $error) {
            return new Response($error->getMessage(), 403, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
        } catch (InvalidArgumentException $error) {
            $this->flash->add($error->getMessage(), 'error');

            return Response::redirect($this->returnTo($request->post['return_to'] ?? null, null));
        }
        $status = AppointmentStatus::from((string) $request->post['status']);
        $this->flash->add('Appointment marked ' . $status->label() . '.');

        return Response::redirect($this->returnTo($request->post['return_to'] ?? null, $childId));
    }

    private function form(string $id, array $input, ?string $error = null): Response
    {
        $child = $this->children->profile($id);
        if ($child === null) {
            return new Response('Child record not found.', 404, self::HEADERS);
        }
        if ($child['archived_at'] !== null) {
            return new Response('Restore this child record before booking an appointment.', 409, self::HEADERS);
        }
        $values = [];
        foreach (['doctor_id', 'scheduled_date', 'scheduled_time', 'reason', 'notes'] as $field) {
            $values[$field] = is_string($input[$field] ?? null) ? $input[$field] : '';
        }
        $user = $this->auth->currentUser();

        return new Response($this->view->render('appointments/create', [
            'title' => 'Book appointment', 'userName' => $user['name'] ?? null,
            'navigation' => Navigation::for($this->auth->currentUser()['role'] ?? '', '/children'), 'child' => $child, 'values' => $values,
            'doctors' => $this->appointments->doctors(), 'error' => $error, 'today' => date('Y-m-d'),
            'csrfToken' => $this->csrf->token(),
        ]), $error === null ? 200 : 422, self::HEADERS);
    }

    /** Return only to the appointment list or a child's Appointments tab. */
    private function returnTo(mixed $path, ?int $childId): string
    {
        if (is_string($path) && (preg_match('~\A/appointments(?:\?[A-Za-z0-9_=&%.-]*)?\z~', $path) === 1
            || preg_match('~\A/children/[1-9][0-9]{0,9}\?tab=appointments\z~', $path) === 1)) {
            return $path;
        }

        return $childId === null ? '/appointments' : '/children/' . $childId . '?tab=appointments';
    }
}
