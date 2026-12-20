<?php

declare(strict_types=1);

namespace Pediacare\Controllers;

use Pediacare\Support\Navigation;
use InvalidArgumentException;
use OutOfBoundsException;
use Pediacare\Core\Csrf;
use Pediacare\Core\Flash;
use Pediacare\Core\Request;
use Pediacare\Core\Response;
use Pediacare\Core\View;
use Pediacare\Services\AuthService;
use Pediacare\Services\ChildService;
use Pediacare\Services\MedicalRecordService;
use Pediacare\Validation\MedicalRecordValidator;

final class MedicalRecordController
{
    private const HEADERS = ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store'];

    public function __construct(
        private readonly MedicalRecordService $records,
        private readonly ChildService $children,
        private readonly AuthService $auth,
        private readonly Csrf $csrf,
        private readonly Flash $flash,
        private readonly View $view
    ) {
    }

    public function create(Request $request, string $id, string $type): Response
    {
        $defaults = ['allergy_type' => 'FOOD', 'severity' => 'MILD', 'status' => 'ACTIVE', 'start_date' => date('Y-m-d')];

        return $this->form($id, $type, null, $defaults);
    }

    public function store(Request $request, string $id, string $type): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }
        try {
            $this->records->create($type, $id, $request->post, (int) $user['id']);
        } catch (OutOfBoundsException) {
            return new Response('Record not found.', 404, self::HEADERS);
        } catch (InvalidArgumentException $error) {
            return $this->form($id, $type, null, $request->post, $error->getMessage());
        }
        $this->flash->add(ucfirst(MedicalRecordValidator::TYPES[$type]['singular']) . ' saved.');

        return Response::redirect('/children/' . (int) $id . '?tab=medical');
    }

    public function edit(Request $request, string $id, string $type, string $entryId): Response
    {
        $entry = $this->records->entry($type, $id, $entryId);
        if ($entry === null) {
            return new Response('Medical record not found.', 404, self::HEADERS);
        }
        $values = array_map(static fn (mixed $value): string => (string) $value, $entry);

        return $this->form($id, $type, $entry, $values);
    }

    public function update(Request $request, string $id, string $type, string $entryId): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }
        try {
            $this->records->update($type, $id, $entryId, $request->post, (int) $user['id']);
        } catch (OutOfBoundsException) {
            return new Response('Medical record not found.', 404, self::HEADERS);
        } catch (InvalidArgumentException $error) {
            $entry = $this->records->entry($type, $id, $entryId);
            if ($entry === null) {
                return new Response('Medical record not found.', 404, self::HEADERS);
            }

            return $this->form($id, $type, $entry, $request->post, $error->getMessage());
        }
        $this->flash->add(ucfirst(MedicalRecordValidator::TYPES[$type]['singular']) . ' updated.');

        return Response::redirect('/children/' . (int) $id . '?tab=medical');
    }

    public function archive(Request $request, string $id, string $type, string $entryId): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }
        if (($request->post['confirm'] ?? null) !== '1') {
            $entry = $this->records->entry($type, $id, $entryId);
            if ($entry === null) {
                return new Response('Medical record not found.', 404, self::HEADERS);
            }

            return $this->form($id, $type, $entry, array_map(static fn (mixed $value): string => (string) $value, $entry),
                'Tick the confirmation box to archive this entry.');
        }
        try {
            $this->records->archive($type, $id, $entryId, (int) $user['id']);
        } catch (OutOfBoundsException) {
            return new Response('Medical record not found.', 404, self::HEADERS);
        } catch (InvalidArgumentException $error) {
            return new Response($error->getMessage(), 409, self::HEADERS);
        }
        $this->flash->add(ucfirst(MedicalRecordValidator::TYPES[$type]['singular']) . ' archived.');

        return Response::redirect('/children/' . (int) $id . '?tab=medical');
    }

    private function form(string $id, string $type, ?array $entry, array $input, ?string $error = null): Response
    {
        if (!MedicalRecordValidator::isType($type)) {
            return new Response('Medical record not found.', 404, self::HEADERS);
        }
        $child = $this->children->profile($id);
        if ($child === null) {
            return new Response('Child record not found.', 404, self::HEADERS);
        }
        if ($child['archived_at'] !== null) {
            return new Response('Restore this child record before changing medical records.', 409, self::HEADERS);
        }
        $values = [];
        foreach (MedicalRecordValidator::FIELDS[$type] as $field) {
            $values[$field] = is_string($input[$field] ?? null) ? $input[$field] : '';
        }
        $base = '/children/' . (int) $child['id'] . '/medical/' . $type;
        $singular = MedicalRecordValidator::TYPES[$type]['singular'];

        return new Response($this->view->render('medical/form', [
            'title' => ($entry === null ? 'Add ' : 'Edit ') . $singular, 'userName' => $this->auth->currentUser()['name'] ?? null,
            'navigation' => Navigation::for($this->auth->currentUser()['role'] ?? '', '/children'), 'child' => $child, 'type' => $type,
            'singular' => $singular, 'entry' => $entry, 'values' => $values, 'error' => $error,
            'action' => $entry === null ? $base : $base . '/' . (int) $entry['id'],
            'archiveAction' => $entry === null ? null : $base . '/' . (int) $entry['id'] . '/archive',
            'allergyTypes' => MedicalRecordValidator::ALLERGY_TYPES, 'severities' => MedicalRecordValidator::SEVERITIES,
            'conditionStatuses' => MedicalRecordValidator::CONDITION_STATUSES,
            'today' => date('Y-m-d'), 'csrfToken' => $this->csrf->token(),
        ]), $error === null ? 200 : 422, self::HEADERS);
    }
}
