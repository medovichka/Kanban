<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controller;
use App\Http\InteractsWithSession;
use App\Http\Request;
use App\Http\Response;
use App\Http\View;
use App\Models\User;
use App\Session\Session;
use App\Session\SessionManager;
use App\Weather\BetService;
use App\Weather\WeatherService;
use Throwable;

/**
 * Общая страница погоды: прогноз Кирова на несколько дней виден всем,
 * а форма ставки показывается только авторизованным пользователям.
 * Форма работает без JS: обычный POST на /weather, результат — flash.
 */
final class WeatherController extends Controller
{
    use InteractsWithSession;

    public function handle(Request $request): Response
    {
        $session = $this->session();
        $user = $this->user();
        $flashes = [];

        if ($session !== null) {
            [$flashes] = $this->flashes($session);
        }

        $weather = WeatherService::fromConfig();
        $bets = new BetService();

        $error = null;
        $forecast = ['days' => []];

        try {
            $forecast = $weather->forecast();
        } catch (Throwable $e) {
            $error = $e->getMessage();
            $this->logger()->warning('Weather: cannot load forecast', ['exception' => $e]);
        }

        if ($request->isPost()) {
            if ($user === null) {
                return $this->redirect('/login?next=%2Fweather');
            }

            $date = $request->input('date');
            $choice = $request->input('choice');
            $stake = (int) $request->input('stake', '0');

            try {
                $bets->placeBet($user, $date, $choice, $stake);
                $this->sessionOrCreate()->flash('success', sprintf('Ставка принята: %s — %d ед.', $date, $stake));
            } catch (\InvalidArgumentException $e) {
                $this->sessionOrCreate()->flash('error', $e->getMessage());
            }

            return $this->redirect('/weather');
        }

        if ($user !== null) {
            $bets->grantDaily($user);
            $user->refresh();
        }

        $body = $this->renderPage($session, $user, $forecast, $bets, $error, $flashes);

        return $this->view(View::page('Погода', $body));
    }

    private function renderPage(
        ?Session $session,
        ?User $user,
        array $forecast,
        BetService $bets,
        ?string $error,
        array $flashes,
    ): string {
        $body = View::nav(
            $user?->displayName(),
            $session !== null ? SessionManager::csrfToken($session) : null,
        );
        $body .= '<h1>Погода в ' . $this->h(WeatherService::CITY_LOCATIVE) . '</h1>';

        if (isset($flashes['success'])) {
            $body .= '<p class="notice notice-ok">' . $this->h((string) $flashes['success']) . '</p>';
        }

        if (isset($flashes['error'])) {
            $body .= '<p class="notice notice-error">' . $this->h((string) $flashes['error']) . '</p>';
        }

        if ($error !== null) {
            $body .= '<p class="notice notice-error">Погода недоступна: ' . $this->h($error) . '</p>';
        }

        if ($forecast['days'] === []) {
            $body .= '<p>Прогноза сейчас нет.</p>';
            $body .= $this->betsSection($session, $user, $bets, []);
            return $body;
        }

        $body .= '<table><tr><th>Дата</th><th>Температура</th><th>Описание</th><th>Часы</th></tr>';
        foreach ($forecast['days'] as $day) {
            $descriptions = [];

            foreach ($day['items'] as $item) {
                if ($item['description'] !== '') {
                    $descriptions[$item['description']] = true;
                }
            }

            $times = array_map(static fn (array $item): string => $item['time'] . ' ' . $item['temp'] . '°', $day['items']);

            $body .= '<tr>'
                . '<td>' . $this->h($day['date']) . '</td>'
                . '<td>' . $this->h(WeatherService::temperatureRange((float) $day['temp_min'], (float) $day['temp_max'])) . '</td>'
                . '<td>' . $this->h(implode(', ', array_keys($descriptions))) . '</td>'
                . '<td>' . $this->h(implode(', ', $times)) . '</td>'
                . '</tr>';
        }
        $body .= '</table>';

        $body .= $this->betsSection($session, $user, $bets, $forecast['days']);

        return $body;
    }

    private function betsSection(?Session $session, ?User $user, BetService $bets, array $days): string
    {
        if ($user === null || $session === null) {
            return '<section><h2>Ставки на прогноз</h2>'
                . '<p>Чтобы делать ставки, <a href="/login">войдите</a> или <a href="/register">зарегистрируйтесь</a>. '
                . 'Прогноз выше виден всем.</p></section>';
        }

        $allowed = $bets->allowedDates();
        $stats = $bets->stats($user);
        $csrf = SessionManager::csrfToken($session);

        $body = '<section><h2>Ставки на прогноз</h2>'
            . '<p>Баланс: <strong>' . $this->h((string) $stats['balance']) . '</strong> ед. '
            . 'Каждый день начисляется ' . BetService::GRANT_UNITS . ' ед.</p>'
            . '<p>Сегодня ' . $this->h(BetService::today()) . '. Ставить можно на '
            . $this->h($allowed['min']) . ' — ' . $this->h($allowed['max'])
            . ' (минимум через ' . BetService::MIN_DAYS . ' дня).</p>';

        $body .= '<form method="post" action="/weather">'
            . '<input type="hidden" name="_csrf" value="' . $this->h($csrf) . '">'
            . '<p><label>Дата <select name="date">';

        foreach ($this->candidateDates($allowed, $days) as $date) {
            $body .= '<option value="' . $this->h($date) . '">' . $this->h($date) . '</option>';
        }

        $body .= '</select></label></p>'
            . '<p><label>Ставка <select name="stake">';
        foreach (BetService::STAKES as $stake) {
            $body .= '<option value="' . $stake . '">' . $stake . '</option>';
        }
        $body .= '</select></label></p>'
            . '<p><label><input type="radio" name="choice" value="yes" checked> Сбудется</label>'
            . ' <label><input type="radio" name="choice" value="no"> Не сбудется</label></p>'
            . '<p><button type="submit">Сделать ставку</button></p>'
            . '</form>';

        $betsRows = $bets->betsFor($user);

        if ($betsRows !== []) {
            $body .= '<table><tr><th>Дата</th><th>Прогноз</th><th>Ставка</th><th>Статус</th><th>Выигрыш</th></tr>';
            foreach ($betsRows as $row) {
                $body .= '<tr><td>' . $this->h((string) $row->target_date) . '</td>'
                    . '<td>' . $this->h($bets->choiceLabel((string) $row->choice)) . '</td>'
                    . '<td>' . $this->h((string) $row->stake) . '</td>'
                    . '<td>' . $this->h((string) $row->status) . '</td>'
                    . '<td>' . $this->h($row->payout === null ? '—' : (string) $row->payout) . '</td></tr>';
            }
            $body .= '</table>';
        }

        return $body . '</section>';
    }

    /**
     * @return list<string>
     */
    private function candidateDates(array $allowed, array $days): array
    {
        $dates = [];

        foreach ($days as $day) {
            $date = (string) ($day['date'] ?? '');
            if ($date >= $allowed['min'] && $date <= $allowed['max']) {
                $dates[$date] = true;
            }
        }

        if ($dates === []) {
            $dates[$allowed['min']] = true;
        }

        return array_keys($dates);
    }
}
