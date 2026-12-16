<?php

declare(strict_types=1);

namespace App\Cron\Jobs;

use App\Cron\CronContext;
use App\Cron\CronResult;
use App\Cron\JobInterface;
use App\Weather\BetService;
use App\Weather\BetResolver;
use App\Weather\WeatherService;

/**
 * Cron: каждый день в 00:05 раздаёт валюту пользователям и проверяет
 * ставки, чей день наступил.
 */
final class WeatherBetsJob implements JobInterface
{
    public static function name(): string
    {
        return 'weather.bets';
    }

    public static function schedule(): string
    {
        return '5 0 * * *';
    }

    public function run(CronContext $context): CronResult
    {
        $bets = new BetService();
        $weather = WeatherService::fromConfig();
        $resolver = new BetResolver($weather, $bets);

        $grants = 0;
        $users = \App\Models\User::query()->select(['id', 'balance'])->get();

        foreach ($users as $user) {
            if ($bets->grantDaily($user)) {
                $grants++;
            }
        }

        $resolved = $resolver->resolveDue($context->now);

        return CronResult::ok(sprintf(
            'Начислено валюты пользователям: %d; проверено дат: %d, закрыто ставок: %d, выиграло: %d',
            $grants,
            $resolved['checked'],
            $resolved['resolved'],
            $resolved['won'],
        ));
    }
}
