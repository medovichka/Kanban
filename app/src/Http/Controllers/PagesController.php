<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Config;
use App\Http\Controller;
use App\Http\InteractsWithSession;
use App\Http\Request;
use App\Http\Response;
use App\Http\View;
use App\Session\SessionManager;

final class PagesController extends Controller
{
    use InteractsWithSession;

    public function handle(Request $request): Response
    {
        $session = $this->session();
        $user = $this->user();

        $name = $this->h((string) Config::get('app.name', 'Kanban'));

        $body = View::nav(
            $user?->displayName(),
            $session !== null ? SessionManager::csrfToken($session) : null,
        )
            . '<h1>О проекте</h1>'
            . '<p>' . $name . ' — канбан-доска с досками, колонками и карточками. '
            . 'Создайте доску, разложите по колонкам и переносите карточки между ними.</p>'
            . '<p><a href="/boards">Перейти к доскам</a></p>';

        return $this->view(View::page('О проекте', $body));
    }
}
