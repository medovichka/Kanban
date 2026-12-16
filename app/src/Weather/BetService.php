<?php

declare(strict_types=1);

namespace App\Weather;

use App\Config;
use App\Database\Connection;
use App\Models\User;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Валюта и ставки на прогноз погоды.
 *
 * Правила:
 * - каждый календарный день пользователю начисляется 22 единицы (GRANT_UNITS),
 *   начисление идемпотентно — отмечается в wallet_daily_grants;
 * - сегодня 14-е → минимальная дата ставки 16-е (MIN_DAYS = 2), дальше —
 *   в пределах горизонта прогноза (MAX_DAYS = 5);
 * - ставка «прогноз сбудется / не сбудется» списывает stake единиц,
 *   а в день target_date проверяющая задача фиксирует фактическую погоду
 *   и раздаёт валюту: сбудется — +2·stake, не сбудется — 0.
 */
final class BetService
{
    public const CHOICE_YES = 'yes';

    public const CHOICE_NO = 'no';

    public const GRANT_UNITS = 22;

    public const MIN_DAYS = 2;

    public const MAX_DAYS = 5;

    public const STAKES = [1, 5, 10, 22];

    public const STATUS_PENDING = 'pending';

    public const STATUS_WON = 'won';

    public const STATUS_LOST = 'lost';

    private const TIMEZONE = 'Europe/Kirov';

    public function __construct(
        private readonly ?int $now = null,
    ) {
    }

    public static function today(?int $now = null): string
    {
        return (new DateTimeImmutable('@' . ($now ?? time())))
            ->setTimezone(new DateTimeZone(self::TIMEZONE))
            ->format('Y-m-d');
    }

    public static function dateShift(string $date, int $days): string
    {
        return (new DateTimeImmutable($date . ' 00:00:00', new DateTimeZone(self::TIMEZONE)))
            ->modify(sprintf('%+d day', $days))
            ->format('Y-m-d');
    }

    /**
     * Начислить валюту за сегодня, если ещё не начисляли. Возвращает true,
     * если начисление произошло (нужно, чтобы продлить сессию/показать flash).
     */
    public function grantDaily(User $user): bool
    {
        $today = self::today($this->now);
        $db = Connection::capsule();

        $exists = $db->table('wallet_daily_grants')
            ->where('user_id', $user->getKey())
            ->where('grant_date', $today)
            ->exists();

        if ($exists) {
            return false;
        }

        $db->getConnection()->transaction(function () use ($db, $user, $today): void {
            $db->table('wallet_daily_grants')->insert([
                'user_id' => (int) $user->getKey(),
                'grant_date' => $today,
                'amount' => self::GRANT_UNITS,
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            $db->table('users')
                ->where('id', $user->getKey())
                ->increment('balance', self::GRANT_UNITS);
        });

        $user->refresh();

        return true;
    }

    public function balance(User $user): int
    {
        return (int) $user->balance;
    }

    /**
     * Минимальная и максимальная дата, на которую сегодня можно ставить.
     *
     * @return array{min: string, max: string}
     */
    public function allowedDates(): array
    {
        $today = self::today($this->now);

        return [
            'min' => self::dateShift($today, self::MIN_DAYS),
            'max' => self::dateShift($today, self::MAX_DAYS),
        ];
    }

    public function isAllowedDate(string $date): bool
    {
        $allowed = $this->allowedDates();

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1
            && $date >= $allowed['min']
            && $date <= $allowed['max'];
    }

    /**
     * Сделать ставку. Возвращает строку созданной ставки.
     *
     * @throws InvalidArgumentException — ошибки валидации для пользователя
     */
    public function placeBet(User $user, string $date, string $choice, int $stake): object
    {
        if (!in_array($choice, [self::CHOICE_YES, self::CHOICE_NO], true)) {
            throw new InvalidArgumentException('Нужно выбрать «сбудется» или «не сбудется».');
        }

        if (!$this->isAllowedDate($date)) {
            $allowed = $this->allowedDates();
            throw new InvalidArgumentException(sprintf(
                'Ставка возможна на дату с %s по %s (минимум через %d дня).',
                $allowed['min'],
                $allowed['max'],
                self::MIN_DAYS,
            ));
        }

        if ($stake < 1 || $stake > 100) {
            throw new InvalidArgumentException('Ставка — целое число от 1 до 100.');
        }

        $db = Connection::capsule();

        $bet = $db->getConnection()->transaction(function () use ($db, $user, $date, $choice, $stake): object {
            $current = (int) $db->table('users')->where('id', $user->getKey())->lockForUpdate()->value('balance');

            if ($current < $stake) {
                throw new InvalidArgumentException('Недостаточно валюты на балансе.');
            }

            $db->table('users')->where('id', $user->getKey())->decrement('balance', $stake);

            $id = $db->table('weather_bets')->insertGetId([
                'user_id' => (int) $user->getKey(),
                'target_date' => $date,
                'choice' => $choice,
                'stake' => $stake,
                'status' => self::STATUS_PENDING,
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            return (object) $db->table('weather_bets')->where('id', $id)->first();
        });

        $user->refresh();

        return $bet;
    }

    /**
     * Мои ставки, свежие сверху.
     *
     * @return list<object>
     */
    public function betsFor(User $user, int $limit = 30): array
    {
        return Connection::capsule()->table('weather_bets')
            ->where('user_id', $user->getKey())
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->all();
    }

    /**
     * Рассчитать ставки на дату. Вызывается проверяющей задачей в 00:00 дня
     * ставки: для каждого прогноза (poll) берём, сбылся ли он, и раздаём
     * валюту (сбылся — +2·stake, не сбылся — 0).
     *
     * @return array{resolved: int, won: int, total: int}
     */
    public function resolveForDate(string $date, bool $outcome): array
    {
        $db = Connection::capsule();
        $bets = $db->table('weather_bets')
            ->where('target_date', $date)
            ->where('status', self::STATUS_PENDING)
            ->get()
            ->all();

        $won = 0;

        foreach ($bets as $bet) {
            $isYes = $bet->choice === self::CHOICE_YES;
            $correct = $isYes === $outcome;
            $payout = $correct ? (int) $bet->stake * 2 : 0;

            $db->getConnection()->transaction(function () use ($db, $bet, $payout, $outcome, $won): void {
                $db->table('weather_bets')->where('id', $bet->id)->update([
                    'status' => $payout > 0 ? self::STATUS_WON : self::STATUS_LOST,
                    'payout' => $payout,
                    'poll' => $outcome ? 1 : 0,
                    'resolved_at' => date('Y-m-d H:i:s'),
                ]);

                if ($payout > 0) {
                    $db->table('users')->where('id', $bet->user_id)->increment('balance', $payout);
                }
            });

            if ($payout > 0) {
                $won++;
            }
        }

        return ['resolved' => count($bets), 'won' => $won, 'total' => count($bets)];
    }

    /**
     * Статистика пользователя для личного кабинета/страницы погоды.
     *
     * @return array{balance: int, pending: int, won: int, lost: int, total_stake: int}
     */
    public function stats(User $user): array
    {
        $db = Connection::capsule();
        $rows = $db->table('weather_bets')->where('user_id', $user->getKey())->get()->all();
        $pending = $won = $lost = 0;
        $totalStake = 0;

        foreach ($rows as $row) {
            $totalStake += (int) $row->stake;

            match ($row->status) {
                self::STATUS_PENDING => $pending++,
                self::STATUS_WON => $won++,
                self::STATUS_LOST => $lost++,
                default => null,
            };
        }

        return [
            'balance' => (int) $user->balance,
            'pending' => $pending,
            'won' => $won,
            'lost' => $lost,
            'total_stake' => $totalStake,
        ];
    }

    public function choiceLabel(string $choice): string
    {
        return $choice === self::CHOICE_YES ? 'Сбудется' : 'Не сбудется';
    }
}
