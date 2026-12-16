<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Request;
use App\Http\Response;
use App\Session\SessionManager;

final class VerifyCsrfToken
{
    public static function handle(Request $request, callable $next, SessionManager $sessions): Response
    {
        if (in_array($request->method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        $id = (string) $request->cookie($sessions->cookieName(), '');
        $session = $id !== '' ? $sessions->find($id) : null;
        $isApi = str_starts_with($request->path, '/api');

        $isLogout = $request->path === '/logout';

        if ($session === null) {
            if ($isLogout && !$isApi) {
                return Response::redirect('/');
            }

            return $isApi
                ? Response::json(['error' => 'csrf_token_mismatch'], 419)
                : Response::html('<h1>419</h1><p>Сессия истекла, войдите заново.</p>', 419);
        }

        $token = $request->input('_csrf', $request->header('X-CSRF-Token') ?? '');

        if (!SessionManager::csrfValid($session, $token)) {
            // Выход — не разрушающее действие: сессия просто удаляется.
            // Если вкладка со старым токеном (например, после входа в другом
            // окне) нажала «Выйти», не показываем ошибку, а просто выходим.
            if ($isLogout && !$isApi && $session->userId > 0) {
                return $next($request);
            }

            return $isApi
                ? Response::json(['error' => 'csrf_token_mismatch'], 419)
                : Response::html('<h1>419</h1><p>CSRF-токен недействителен.</p>', 419);
        }

        return $next($request);
    }
}
