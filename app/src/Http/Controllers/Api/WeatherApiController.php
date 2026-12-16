<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controller;
use App\Http\InteractsWithSession;
use App\Http\Request;
use App\Http\Response;
use App\Weather\BetService;
use App\Weather\WeatherService;
use Throwable;

/**
 * JSON API для погоды и ставок.
 *
 *   GET  /api/weather          — прогноз Кирова по дням (публичный)
 *   GET  /api/bets             — мои ставки, баланс и допустимые даты
 *   POST /api/bets             — сделать ставку {date, choice, stake}
 */
final class WeatherApiController extends Controller
{
    use InteractsWithSession;

    public function handle(Request $request): Response
    {
        return match ($this->action()) {
            'weather' => $this->weather(),
            'myBets' => $this->myBets(),
            'place' => $this->placeBet($request),
            default => $this->json(['error' => 'not_found'], 404),
        };
    }

    private function weather(): Response
    {
        try {
            $forecast = WeatherService::fromConfig()->forecast();
        } catch (Throwable $e) {
            return $this->json(['error' => 'weather_unavailable', 'message' => $e->getMessage()], 503);
        }

        return $this->json([
            'city' => WeatherService::CITY,
            'timezone' => WeatherService::TIMEZONE,
            'updated_at' => $forecast['updated_at'],
            'days' => array_map(static fn (array $day): array => [
                'date' => $day['date'],
                'temp_min' => $day['temp_min'],
                'temp_max' => $day['temp_max'],
                'items' => $day['items'],
            ], $forecast['days']),
        ]);
    }

    private function myBets(): Response
    {
        $user = $this->user();

        if ($user === null) {
            return $this->json(['error' => 'unauthorized'], 401);
        }

        $bets = new BetService();
        $bets->grantDaily($user);
        $user->refresh();

        return $this->json([
            'balance' => $bets->balance($user),
            'daily_units' => BetService::GRANT_UNITS,
            'allowed_dates' => $bets->allowedDates(),
            'stats' => $bets->stats($user),
            'bets' => array_map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'target_date' => (string) $row->target_date,
                'choice' => (string) $row->choice,
                'stake' => (int) $row->stake,
                'status' => (string) $row->status,
                'payout' => $row->payout === null ? null : (int) $row->payout,
            ], $bets->betsFor($user)),
        ]);
    }

    private function placeBet(Request $request): Response
    {
        $user = $this->user();

        if ($user === null) {
            return $this->json(['error' => 'unauthorized'], 401);
        }

        $date = (string) $request->raw('date', '');
        $choice = (string) $request->raw('choice', '');
        $stake = (int) $request->raw('stake', 0);

        $bets = new BetService();
        $bets->grantDaily($user);
        $user->refresh();

        try {
            $bet = $bets->placeBet($user, $date, $choice, $stake);
        } catch (\InvalidArgumentException $e) {
            return $this->json([
                'error' => 'validation_failed',
                'errors' => [$e->getMessage()],
            ], 422);
        }

        return $this->json([
            'bet' => [
                'id' => (int) $bet->id,
                'target_date' => (string) $bet->target_date,
                'choice' => (string) $bet->choice,
                'stake' => (int) $bet->stake,
                'status' => (string) $bet->status,
            ],
            'balance' => $bets->balance($user),
        ], 201);
    }
}
