<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Request;
use App\Http\Response;
use App\Models\User;
use App\Repository\UserRepository;
use App\Session\SessionManager;

/**
 * Служебные страницы доступны только владельцу — первому созданному
 * аккаунту (минимальный id). Остальным отвечаем 404: служебных страниц
 * как бы не существует.
 */
final class Admin
{
    public static function handle(Request $request, callable $next, SessionManager $sessions, UserRepository $users): Response
    {
        $cookie = (string) $request->cookie($sessions->cookieName(), '');
        $session = $cookie !== '' ? $sessions->find($cookie) : null;

        if ($session === null || $session->userId <= 0 || $users->find($session->userId) === null) {
            return Response::html('<h1>404</h1><p>Страница не найдена.</p>', 404);
        }

        $firstId = User::query()->orderBy('id')->value('id');

        if ((int) $firstId !== (int) $session->userId) {
            return Response::html('<h1>404</h1><p>Страница не найдена.</p>', 404);
        }

        return $next($request);
    }
}
