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

    protected function parameters(): array
    {
        return [
            new EmailParameter('email', 'Email', 1, 150),
            new PasswordParameter('password', 'Пароль'),
        ];
    }

    public function execute(): ResponseModel
    {
        $this->result = $this->auth->login(
            $this->request,
            (string) $this->value('email'),
            (string) $this->value('password'),
        );

        if ($this->result->success && $this->result->session !== null) {
            return (new RedirectResponse('/dashboard'))->withSession($this->result->session);
        }

        return (new RedirectResponse('/login'))->withSession($this->failureSession());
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
