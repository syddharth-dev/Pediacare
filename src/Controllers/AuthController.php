<?php

declare(strict_types=1);

namespace Pediacare\Controllers;

use Pediacare\Services\WorkspaceService;
use Pediacare\Support\Navigation;
use Pediacare\Core\Csrf;
use Pediacare\Core\Request;
use Pediacare\Core\Response;
use Pediacare\Core\View;
use Pediacare\Services\AuthService;
use Pediacare\Support\Permissions;

final class AuthController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly Csrf $csrf,
        private readonly View $view,
        private readonly ?WorkspaceService $workspace = null
    ) {
    }

    public function home(Request $request): Response
    {
        return Response::redirect('/login');
    }

    public function form(Request $request): Response
    {
        $user = $this->auth->currentUser();

        return new Response($this->view->render('auth/login', [
            'title' => $user !== null ? 'Workspace' : 'Staff login', 'userName' => $user['name'] ?? null,
            'signedIn' => $user !== null, 'csrfToken' => $this->csrf->token(), 'error' => null,
            'navigation' => Navigation::for($this->auth->currentUser()['role'] ?? '', '/login'),
            'workspace' => $user !== null ? $this->workspace?->summary($user['role'] ?? '') : null,
        ]));
    }

    public function login(Request $request): Response
    {
        $email = $request->post['email'] ?? null;
        $password = $request->post['password'] ?? null;

        if (is_string($email) && is_string($password)
            && $this->auth->login($email, $password, $request->ipAddress)
        ) {
            // Spec 002 §4.1: a Doctor lands on the Doctor home; other roles keep the workspace page.
            return Response::redirect(Permissions::allows($this->auth->currentUser()['role'] ?? '', 'doctor.home') ? '/doctor' : '/login');
        }

        return new Response($this->view->render('auth/login', [
            'title' => 'Staff login', 'signedIn' => false, 'csrfToken' => $this->csrf->token(),
            'error' => 'Unable to sign in. Check your email and password, or try again in 15 minutes.',
        ]), 401);
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout();

        return Response::redirect('/login');
    }
}
