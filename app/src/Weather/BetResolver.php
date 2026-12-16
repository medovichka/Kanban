<?php

declare(strict_types=1);

namespace App\Weather;

use App\Database\Connection;
use Throwable;

/**
 * Проверка ставок: в день target_date запрашивает фактическую погоду и
 * закрывает ставки. Разделено с сервисом ставок, чтобы cron-задача и
 * тесты могли работать с разными источниками погоды.
 */
final class BetResolver
{
    public function __construct(
        private readonly WeatherService $weather,
        private readonly BetService $bets,
    ) {
    }

    /**
     * Закрыть все pending-ставки на дату.
     *
     * @return array{resolved: int, won: int, total: int, outcome: bool|null}
     */
    public function resolveDate(string $date): array
    {
        $db = Connection::capsule();

        $pending = $db->table('weather_bets')
            ->where('target_date', $date)
            ->where('status', BetService::STATUS_PENDING)
            ->count();

        if ($pending === 0) {
            return ['resolved' => 0, 'won' => 0, 'total' => 0, 'outcome' => null];
        }

        try {
            $day = $this->weather->dayFor($date);
        } catch (Throwable) {
            // Погоду получить не удалось — ставки остаются pending до
            // следующего тика, чтобы не закрыть их неверным результатом.
            return ['resolved' => 0, 'won' => 0, 'total' => 0, 'outcome' => null];
        }

        // Сбылся ли прогноз: дата присутствует в прогнозе OpenWeather.
        // Если даты уже нет в горизонте прогноза — прогноз не сбылся
        // (никто не получает валюту впустую).
        $outcome = $day !== null;

        $resolved = $this->bets->resolveForDate($date, $outcome);

        return $resolved + ['outcome' => $outcome];
    }

    /**
     * Закрыть все даты, которые наступили и ещё не проверены.
     *
     * @return array{checked: int, resolved: int, won: int}
     */
    public function resolveDue(?int $now = null): array
    {
        $db = Connection::capsule();
        $today = BetService::today($now);

        $dates = $db->table('weather_bets')
            ->where('status', BetService::STATUS_PENDING)
            ->where('target_date', '<=', $today)
            ->distinct()
            ->pluck('target_date')
            ->all();

        $resolved = 0;
        $won = 0;

        foreach ($dates as $date) {
            $result = $this->resolveDate((string) $date);
            $resolved += $result['resolved'];
            $won += $result['won'];
        }

        return ['checked' => count($dates), 'resolved' => $resolved, 'won' => $won];
    }
}
