<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controller;
use App\Http\InteractsWithSession;
use App\Http\Request;
use App\Http\Response;
use App\Http\View;
use App\Session\SessionManager;

final class BoardsPageController extends Controller
{
    use InteractsWithSession;

    public function handle(Request $request): Response
    {
        $session = $this->session();
        $user = $this->user();

        if ($session === null || $user === null) {
            return $this->redirect('/login?next=%2Fboards');
        }

        $csrf = SessionManager::csrfToken($session);

        $body = View::render('boards', [
            'nav' => View::nav($user->displayName(), $csrf),
            'csrfToken' => $csrf,
        ]);

        return $this->attachSession(
            $this->view(View::page(
                'Доски',
                $body,
                'Kanban',
                "\n    " . '<link rel="stylesheet" href="/assets/boards.css">'
                . "\n    " . '<script src="/assets/boards.js" type="module"></script>',
            )),
            $session,
        );
    }
}
