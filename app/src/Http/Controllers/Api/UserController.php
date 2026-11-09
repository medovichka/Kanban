<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Auth\Authenticator;
use App\Http\Controller;
use App\Http\InteractsWithSession;
use App\Http\Request;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Response;
use App\Session\Session;
use App\Session\SessionManager;

/**
 * Пользовательское API для SPA и мобильных клиентов: те же Authenticator и
 * Requests, что у HTML-форм, но ответ — JSON и статус-коды, а не редирект
 * с flash-сообщениями. Сессия по-прежнему живёт в БД и отдаётся cookie.
 */
final class UserController extends Controller
{
    use InteractsWithSession;

    public function handle(Request $request): Response
    {
        return match ($this->action()) {
            'register' => $this->register($request),
            'login' => $this->login($request),
            'logout' => $this->logout($request),
            default => $this->json(['error' => 'not_found'], 404),
        };
    }

    private function register(Request $request): Response
    {
        $form = new RegisterRequest($request, $this->service(Authenticator::class));

        if (!$form->isValid()) {
            return $this->validationFailed($form->errors());
        }

        $result = $form->register();

        if (!$result->success || $result->session === null) {
            return $this->json(['error' => 'registration_failed', 'errors' => $result->errors], 422);
        }

        return $this->authenticated($result->session, $result->user->toApi(), 201);
    }

    private function login(Request $request): Response
    {
        $form = new LoginRequest($request, $this->service(Authenticator::class));

        if (!$form->isValid()) {
            return $this->validationFailed($form->errors());
        }

        $result = $form->loginAttempt();

        if (!$result->success || $result->session === null) {
            return $this->json(['error' => 'invalid_credentials', 'errors' => $result->errors], 401);
        }

        return $this->authenticated($result->session, $result->user->toApi());
    }

    private function logout(Request $request): Response
    {
        $this->service(Authenticator::class)->logout($request);

        return $this->attachSession($this->json(['logged_out' => true]), $this->sessionOrCreate());
    }

    private function authenticated(Session $session, array $user, int $status = 200): Response
    {
        return $this->attachSession(
            $this->json([
                'user' => $user,
                'csrf_token' => SessionManager::csrfToken($session),
            ], $status),
            $session,
        );
    }

    private function validationFailed(array $errors): Response
    {
        return $this->json(['error' => 'validation_failed', 'errors' => $errors], 422);
    }
}
