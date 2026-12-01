<?php

declare(strict_types=1);

namespace App\Http;

use App\Models\User;
use App\Repository\UserRepository;
use App\Session\Session;
use App\Session\SessionManager;

trait InteractsWithSession
{
    private ?Session $currentSession = null;

    private bool $currentSessionLoaded = false;

    protected function sessions(): SessionManager
    {
        return $this->service(SessionManager::class);
    }

    protected function session(bool $refresh = false): ?Session
    {
        if ($this->currentSessionLoaded && !$refresh) {
            return $this->currentSession;
        }

        $this->currentSessionLoaded = true;
        $this->currentSession = $this->loadSession();
        $this->syncCookie();

        return $this->currentSession;
    }

    protected function sessionOrCreate(): Session
    {
        $session = $this->session();

        if ($session !== null) {
            return $session;
        }

        $this->currentSession = $this->sessions()->start(0);
        $this->currentSessionLoaded = true;
        $this->syncCookie();

        return $this->currentSession;
    }

    protected function user(): ?User
    {
        $session = $this->session();

        if ($session === null || $session->userId <= 0) {
            return null;
        }

        return $this->service(UserRepository::class)->find($session->userId);
    }

    protected function startSessionInternal(User $user, array $attributes = []): Session
    {
        $this->currentSession = $this->sessions()->start((int) $user->getKey(), $attributes);
        $this->currentSessionLoaded = true;

        return $this->currentSession;
    }

    protected function attachSession(Response $response, Session $session): Response
    {
        return $response->withCookie(
            $this->sessions()->cookieName(),
            $session->id,
            $session->expiresAt,
            '/',
            true,
            isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        );
    }

    protected function detachSession(Response $response): Response
    {
        return $response->withoutCookie($this->sessions()->cookieName());
    }

    protected function csrfToken(): string
    {
        return SessionManager::csrfToken($this->sessionOrCreate());
    }

    protected function csrfInput(): string
    {
        return '<input type="hidden" name="_csrf" value="'
            . htmlspecialchars($this->csrfToken(), ENT_QUOTES, 'UTF-8') . '">';
    }

    protected function flashes(Session $session): array
    {
        [$session, $flashes] = $session->pullFlashes();
        $this->currentSession = $session;

        return [$flashes, $session];
    }

    private function loadSession(): ?Session
    {
        $id = (string) $this->request->cookie($this->sessions()->cookieName(), '');

        return $id !== '' ? $this->sessions()->find($id) : null;
    }

    private function syncCookie(): void
    {
        $session = $this->currentSession;

        if ($session === null) {
            return;
        }

        $_COOKIE[$this->sessions()->cookieName()] = $session->id;
    }

    private function syncSession(?Session $session = null): void
    {
        $session ??= $this->currentSession;

        if ($session === null) {
            return;
        }

        $this->currentSession = $session;
        $this->currentSessionLoaded = true;
        $this->syncCookie();
        $this->sessions()->refresh($session);
    }
}
