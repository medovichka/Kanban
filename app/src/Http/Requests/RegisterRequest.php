<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Auth\AuthResult;
use App\Auth\Authenticator;
use App\Http\Request;
use App\Mvc\Request\AbstractRequest;
use App\Mvc\Request\Parameters\EmailParameter;
use App\Mvc\Request\Parameters\PasswordParameter;
use App\Mvc\Request\Parameters\StringParameter;
use App\Mvc\Response\RedirectResponse;
use App\Mvc\Response\ResponseModel;
use App\Session\Session;

final class RegisterRequest extends AbstractRequest
{
    private ?AuthResult $result = null;

    public function __construct(Request $request, private readonly Authenticator $auth)
    {
        parent::__construct($request);
    }

    protected function parameters(): array
    {
        return [
            new StringParameter('name', 'Имя', 1, 100),
            new EmailParameter('email', 'Email', 1, 150),
            new PasswordParameter('password', 'Пароль'),
        ];
    }

    /**
     * Создаёт пользователя и открывает для него сессию.
     * Вызывается только после isValid(): иначе register() уйдёт в БД
     * с пустыми name/email/password.
     */
    public function register(): AuthResult
    {
        return $this->result = $this->auth->register(
            $this->request,
            (string) $this->value('name'),
            (string) $this->value('email'),
            (string) $this->value('password'),
        );
    }

    public function execute(): ResponseModel
    {
        $result = $this->register();

        if ($result->success && $result->session !== null) {
            return (new RedirectResponse('/dashboard'))->withSession($result->session);
        }

        return (new RedirectResponse('/register'))->withSession($this->failureSession());
    }

    public function failureSession(): Session
    {
        $errors = $this->errors();

        if ($this->result !== null) {
            $errors = [...$errors, ...$this->result->errors];
        }

        return $this->auth->sessionOrStart($this->request)
            ->flash('errors', $errors)
            ->flash('old', [
                'name' => (string) $this->value('name'),
                'email' => (string) $this->value('email'),
            ]);
    }
}
