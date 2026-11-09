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

        $body = View::nav(
            $user?->displayName(),
            $session !== null ? SessionManager::csrfToken($session) : null,
        )
            . '<h1>О проекте</h1>'
            . '<p>' . $this->h((string) Config::get('app.name', 'Kanban')) . ' — учебный канбан-борд.</p>'
            . '<p>Домашнее задание: сессии в БД, cron-задачи и абстрактный контроллер с маршрутизацией.</p>'
            . '<ul>'
            . '<li><code>/api/status</code> — состояние сервиса и метрики</li>'
            . '<li><code>/cron/status</code> — расписание и последние запуски cron-задач</li>'
            . '<li><code>/api/me</code> — текущая сессия в JSON (нужна авторизация)</li>'
            . '</ul>'
            . '<p><a href="/">На главную</a></p>';

        return $this->view(View::page('О проекте', $body));
    }
}
