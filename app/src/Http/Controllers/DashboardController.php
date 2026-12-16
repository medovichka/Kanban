<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Database\Connection;
use App\Http\Controller;
use App\Http\InteractsWithSession;
use App\Http\Request;
use App\Http\Response;
use App\Http\View;
use App\Models\User;
use App\Session\Session;
use App\Session\SessionManager;

final class DashboardController extends Controller
{
    use InteractsWithSession;

    public function handle(Request $request): Response
    {
        $session = $this->session();
        $user = $this->user();

        if ($session === null || $user === null) {
            return $this->redirect('/login');
        }

        if (!$request->isPost()) {
            return $this->show($session, $user);
        }

        return $request->input('action') === 'logout_session'
            ? $this->logoutSession($request, $session, $user)
            : $this->logoutOthers($request, $session, $user);
    }

    private function show(Session $session, User $user): Response
    {
        [$flashes, $session] = $this->flashes($session);

        $body = View::nav($user->displayName(), SessionManager::csrfToken($session)) . '<h1>Личный кабинет</h1>';

        if (isset($flashes['success'])) {
            $body .= '<p class="notice notice-ok">' . $this->h((string) $flashes['success']) . '</p>';
        }

        $body .= '<dl>'
            . '<dt>Имя</dt><dd>' . $this->h($user->displayName()) . '</dd>'
            . '<dt>Email</dt><dd>' . $this->h((string) $user->email) . '</dd>'
            . '<dt>Валюта</dt><dd>' . $this->h((string) $user->balance) . '</dd>'
            . '</dl>';

        $body .= $this->sessionsSection($session);

        return $this->attachSession($this->view(View::page('Кабинет', $body)), $session);
    }

    private function sessionsSection(Session $session): string
    {
        $csrf = SessionManager::csrfToken($session);

        $rows = Connection::capsule()->table('sessions')
            ->where('user_id', $session->userId)
            ->where('expires_at', '>', time())
            ->orderByDesc('last_activity_at')
            ->get()
            ->all();

        $body = '<h2>Активные сессии</h2>';

        if ($rows === []) {
            return $body . '<p>Активных сессий нет.</p>';
        }

        $body .= '<table><tr><th>Устройство</th><th>IP</th><th>Создана</th><th>Активность</th><th></th></tr>';

        foreach ($rows as $row) {
            $rowId = (string) $row->id;
            $isCurrent = $rowId === $session->id;
            $agent = trim((string) ($row->user_agent ?? ''));
            $agent = $agent !== '' ? mb_substr($agent, 0, 70) : 'неизвестно';

            $body .= '<tr><td>' . $this->h($agent) . ($isCurrent ? ' <b>(текущая)</b>' : '') . '</td>'
                . '<td>' . $this->h((string) ($row->ip_address ?? '—')) . '</td>'
                . '<td>' . $this->h(date('Y-m-d H:i', (int) $row->created_at)) . '</td>'
                . '<td>' . $this->h(date('Y-m-d H:i', (int) $row->last_activity_at)) . '</td>'
                . '<td>';

            if (!$isCurrent) {
                $body .= '<form method="post" action="/dashboard">'
                    . '<input type="hidden" name="action" value="logout_session">'
                    . '<input type="hidden" name="session_id" value="' . $this->h($rowId) . '">'
                    . '<input type="hidden" name="_csrf" value="' . $this->h($csrf) . '">'
                    . '<input type="submit" value="Закрыть">'
                    . '</form>';
            }

            $body .= '</td></tr>';
        }

        $body .= '</table>';

        if (count($rows) > 1) {
            $body .= '<form method="post" action="/dashboard">'
                . '<input type="hidden" name="action" value="logout_others">'
                . '<input type="hidden" name="_csrf" value="' . $this->h($csrf) . '">'
                . '<input type="submit" value="Закрыть сессии на других устройствах">'
                . '</form>';
        }

        return $body;
    }

    private function logoutSession(Request $request, Session $session, User $user): Response
    {
        if (!SessionManager::csrfValid($session, $request->input('_csrf'))) {
            return $this->error(419, 'Форма устарела, обновите страницу.');
        }

        $sessionId = $request->input('session_id');

        Connection::capsule()->table('sessions')
            ->where('user_id', $session->userId)
            ->where('id', '!=', $session->id)
            ->where('id', $sessionId)
            ->delete();

        $session = $session->flash('success', 'Сессия закрыта.');

        return $this->attachSession(Response::redirect('/dashboard'), $session);
    }

    private function logoutOthers(Request $request, Session $session, User $user): Response
    {
        if (!SessionManager::csrfValid($session, $request->input('_csrf'))) {
            return $this->error(419, 'Форма устарела, обновите страницу.');
        }

        $deleted = Connection::capsule()->table('sessions')
            ->where('user_id', $session->userId)
            ->where('id', '!=', $session->id)
            ->delete();

        $session = $session->flash('success', 'Закрыто сессий на других устройствах: ' . (int) $deleted);

        return $this->attachSession(Response::redirect('/dashboard'), $session);
    }
}
