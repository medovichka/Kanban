<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Auth\AuthResult;
use App\Auth\Authenticator;
use App\Http\Request;
use App\Mvc\Request\AbstractRequest;
use App\Mvc\Request\Parameters\EmailParameter;
use App\Mvc\Request\Parameters\PasswordParameter;
use App\Mvc\Response\RedirectResponse;
use App\Mvc\Response\ResponseModel;
use App\Session\Session;

final class LoginRequest extends AbstractRequest
{
    private ?AuthResult $result = null;

    public function __construct(Request $request, private readonly Authenticator $auth)
    {
        parent::__construct($request);
    }

    /**
     * Оставляет только безопасный относительный путь: без схемы, хоста и //,
     * чтобы ?next= не превратился в открытый редирект на чужой сайт.
     */
    public static function sanitizeNext(string $next): string
    {
        $next = trim($next);

        if (
            $next === ''
            || !str_starts_with($next, '/')
            || str_starts_with($next, '//')
            || str_contains($next, "\r")
            || str_contains($next, "\n")
        ) {
            return '';
        }

        return $next;
    }

    protected function parameters(): array
    {
        return [
            new EmailParameter('email', 'Email', 1, 150),
            new PasswordParameter('password', 'Пароль'),
        ];
    }

    /**
     * Проверяет пароль и открывает новую сессию.
     * Вызывается только после isValid(), чтобы вход не уходил в БД
     * с пустыми email/password.
     */
    public function loginAttempt(): AuthResult
    {
        return $this->result = $this->auth->login(
            $this->request,
            (string) $this->value('email'),
            (string) $this->value('password'),
        );
    }

    public function execute(): ResponseModel
    {
        $result = $this->loginAttempt();

        $next = self::sanitizeNext($this->request->input('next'));

        if ($result->success && $result->session !== null) {
            return (new RedirectResponse($next !== '' ? $next : '/dashboard'))->withSession($result->session);
        }

        $redirectTo = $next !== '' ? '/login?next=' . rawurlencode($next) : '/login';

        return (new RedirectResponse($redirectTo))->withSession($this->failureSession());
    }

    public function failureSession(): Session
    {
        $errors = $this->errors();

        if ($this->result !== null) {
            $errors = [...$errors, ...$this->result->errors];
        }

        return $this->auth->sessionOrStart($this->request)
            ->flash('errors', $errors)
            ->flash('old', ['email' => (string) $this->value('email')]);
    }
}
