<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\Authenticator;
use App\Http\Controller;
use App\Http\InteractsWithSession;
use App\Http\Request;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\LogoutRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Response;
use App\Http\View;
use App\Mvc\Request\AbstractRequest;
use App\Mvc\Response\ResponseModel;
use App\Session\SessionManager;

final class FrontendController extends Controller
{
    use InteractsWithSession;

    public function handle(Request $request): Response
    {
        return match ($this->action()) {
            'register' => $this->register($request),
            'login' => $this->login($request),
            'logout' => $this->logout($request),
            default => $this->notFound(),
        };
    }

    public function register(Request $request): Response
    {
        if (!$request->isPost()) {
            return $this->registerForm();
        }

        return $this->process(
            new RegisterRequest($request, $this->service(Authenticator::class)),
            '/register',
        );
    }

    public function login(Request $request): Response
    {
        if (!$request->isPost()) {
            return $this->loginForm();
        }

        $next = LoginRequest::sanitizeNext($request->input('next'));
        $redirectTo = $next !== '' ? '/login?next=' . rawurlencode($next) : '/login';

        return $this->process(
            new LoginRequest($request, $this->service(Authenticator::class)),
            $redirectTo,
        );
    }

    public function logout(Request $request): Response
    {
        return $this->reply(
            (new LogoutRequest($request, $this->service(Authenticator::class)))->execute(),
        );
    }

    private function registerForm(): Response
    {
        $session = $this->sessionOrCreate();
        [$flashes, $session] = $this->flashes($session);
        $errors = is_array($flashes['errors'] ?? null) ? $flashes['errors'] : [];
        $old = is_array($flashes['old'] ?? null) ? $flashes['old'] : [];
        $csrf = SessionManager::csrfToken($session);

        $body = View::nav($this->user()?->displayName(), $csrf) . '<h1>Регистрация</h1>';

        if ($errors !== []) {
            $body .= '<p class="notice notice-error">' . $this->h(implode(' ', array_map('strval', $errors))) . '</p>';
        }

        $body .= '<form method="post" action="/register">'
            . '<p><label>Имя<br><input type="text" name="name" required maxlength="100" value="'
            . $this->h((string) ($old['name'] ?? '')) . '"></label></p>'
            . '<p><label>Email<br><input type="email" name="email" required maxlength="150" value="'
            . $this->h((string) ($old['email'] ?? '')) . '"></label></p>'
            . '<p><label>Пароль<br><input type="password" name="password" required minlength="8" maxlength="255"></label></p>'
            . '<input type="hidden" name="_csrf" value="' . $this->h($csrf) . '">'
            . '<p><button type="submit">Зарегистрироваться</button></p>'
            . '</form>'
            . '<p>Уже есть аккаунт? <a href="/login">Войти</a></p>';

        return $this->attachSession($this->view(View::page('Регистрация', $body)), $session);
    }

    private function loginForm(): Response
    {
        $session = $this->sessionOrCreate();
        [$flashes, $session] = $this->flashes($session);
        $errors = is_array($flashes['errors'] ?? null) ? $flashes['errors'] : [];
        $old = is_array($flashes['old'] ?? null) ? $flashes['old'] : [];
        $csrf = SessionManager::csrfToken($session);
        $next = LoginRequest::sanitizeNext((string) $this->request->query('next', ''));

        $body = View::nav($this->user()?->displayName(), $csrf) . '<h1>Вход</h1>';

        if ($errors !== []) {
            $body .= '<p class="notice notice-error">' . $this->h(implode(' ', array_map('strval', $errors))) . '</p>';
        }

        $body .= '<form method="post" action="/login">'
            . '<p><label>Email<br><input type="email" name="email" required maxlength="150" value="'
            . $this->h((string) ($old['email'] ?? '')) . '"></label></p>'
            . '<p><label>Пароль<br><input type="password" name="password" required minlength="8"></label></p>'
            . ($next !== '' ? '<input type="hidden" name="next" value="' . $this->h($next) . '">' : '')
            . '<input type="hidden" name="_csrf" value="' . $this->h($csrf) . '">'
            . '<p><button type="submit">Войти</button></p>'
            . '</form>'
            . '<p>Нет аккаунта? <a href="/register">Зарегистрироваться</a></p>';

        return $this->attachSession($this->view(View::page('Вход', $body)), $session);
    }

    private function process(AbstractRequest $request, string $redirectTo): Response
    {
        if ($request->isValid()) {
            return $this->reply($request->execute());
        }

        $session = $request->failureSession();

        return $this->attachSession(Response::redirect($redirectTo), $session);
    }

    private function reply(ResponseModel $model): Response
    {
        $response = $model->toResponse();

        if ($model->forgetsSession()) {
            return $this->detachSession($response);
        }

        $session = $model->session();

        return $session !== null ? $this->attachSession($response, $session) : $response;
    }
}
