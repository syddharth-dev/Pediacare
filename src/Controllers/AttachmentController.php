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
use Pediacare\Services\AttachmentService;
use Pediacare\Services\AuthService;
use Pediacare\Services\ChildService;
use Pediacare\Validation\AttachmentValidator;

final class AttachmentController
{
    private const HEADERS = ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store'];

    public function __construct(
        private readonly AttachmentService $attachments,
        private readonly ChildService $children,
        private readonly AuthService $auth,
        private readonly Csrf $csrf,
        private readonly Flash $flash,
        private readonly View $view
    ) {
    }

    public function create(Request $request, string $id): Response
    {
        return $this->form($id, []);
    }

    public function store(Request $request, string $id): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }
        try {
            $this->attachments->upload($id, $request->post, $request->files['file'] ?? null, (int) $user['id']);
        } catch (OutOfBoundsException) {
            return new Response('Child record not found.', 404, self::HEADERS);
        } catch (InvalidArgumentException $error) {
            return $this->form($id, $request->post, $error->getMessage());
        }
        $this->flash->add('Attachment uploaded.');

        return Response::redirect('/children/' . (int) $id . '?tab=medical');
    }

    public function download(Request $request, string $id, string $attachmentId): Response
    {
        try {
            $result = $this->attachments->download($id, $attachmentId);
        } catch (OutOfBoundsException) {
            return new Response('Attachment not found.', 404, self::HEADERS);
        }
        $row = $result['attachment'];
        $fallback = 'attachment-' . (int) $row['id'] . '.' . (AttachmentValidator::TYPES[$row['mime_type']] ?? 'bin');

        // RFC 6266: an ASCII fallback name plus the UTF-8 original name.
        return new Response($result['bytes'], 200, [
            'Content-Type' => $row['mime_type'],
            'Content-Disposition' => 'attachment; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode($row['original_name']),
            'Content-Length' => (string) strlen($result['bytes']),
            'Cache-Control' => 'no-store',
        ]);
    }

    public function archive(Request $request, string $id, string $attachmentId): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }
        if (($request->post['confirm'] ?? null) !== '1') {
            $this->flash->add('Tick the confirmation box to archive an attachment.');

            return Response::redirect('/children/' . (int) $id . '?tab=medical');
        }
        try {
            $this->attachments->archive($id, $attachmentId, (int) $user['id']);
        } catch (OutOfBoundsException) {
            return new Response('Attachment not found.', 404, self::HEADERS);
        } catch (InvalidArgumentException $error) {
            return new Response($error->getMessage(), 409, self::HEADERS);
        }
        $this->flash->add('Attachment archived.');

        return Response::redirect('/children/' . (int) $id . '?tab=medical');
    }

    private function form(string $id, array $input, ?string $error = null): Response
    {
        $child = $this->children->profile($id);
        if ($child === null) {
            return new Response('Child record not found.', 404, self::HEADERS);
        }
        if ($child['archived_at'] !== null) {
            return new Response('Restore this child record before adding attachments.', 409, self::HEADERS);
        }
        $values = [];
        foreach (['title', 'document_date'] as $field) {
            $values[$field] = is_string($input[$field] ?? null) ? $input[$field] : '';
        }

        return new Response($this->view->render('medical/attachment', [
            'title' => 'Upload attachment', 'userName' => $this->auth->currentUser()['name'] ?? null,
            'navigation' => Navigation::for($this->auth->currentUser()['role'] ?? '', '/children'), 'child' => $child,
            'values' => $values, 'error' => $error, 'today' => date('Y-m-d'),
            'maxBytes' => AttachmentValidator::MAX_BYTES, 'csrfToken' => $this->csrf->token(),
        ]), $error === null ? 200 : 422, self::HEADERS);
    }
}
