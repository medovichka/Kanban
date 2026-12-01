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

    public function execute(): ResponseModel
    {
        $this->result = $this->auth->register(
            $this->request,
            (string) $this->value('name'),
            (string) $this->value('email'),
            (string) $this->value('password'),
        );

        if ($this->result->success && $this->result->session !== null) {
            return (new RedirectResponse('/dashboard'))->withSession($this->result->session);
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
