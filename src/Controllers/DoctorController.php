<?php

declare(strict_types=1);

namespace Pediacare\Controllers;

use Pediacare\Support\Navigation;
use Pediacare\Core\Csrf;
use Pediacare\Core\Flash;
use Pediacare\Core\Request;
use Pediacare\Core\Response;
use Pediacare\Core\View;
use Pediacare\Services\AuthService;
use Pediacare\Services\DoctorHomeService;

final class DoctorController
{
    public function __construct(
        private readonly DoctorHomeService $home,
        private readonly AuthService $auth,
        private readonly Csrf $csrf,
        private readonly Flash $flash,
        private readonly View $view
    ) {
    }

    public function home(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/login');
        }

        return new Response($this->view->render('doctor/home', [
            'title' => 'Doctor home', 'userName' => $user['name'], 'messages' => $this->flash->pull(),
            'navigation' => Navigation::for($this->auth->currentUser()['role'] ?? '', '/doctor'),
            'home' => $this->home->forDoctor((int) $user['id']), 'csrfToken' => $this->csrf->token(),
            'userId' => (int) $user['id'], 'role' => $user['role'],
        ]), 200, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}
