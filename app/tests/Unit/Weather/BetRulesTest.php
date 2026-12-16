<?php

declare(strict_types=1);

namespace App\Tests\Unit\Weather;

use App\Weather\BetService;
use App\Weather\WeatherService;
use PHPUnit\Framework\TestCase;

final class BetRulesTest extends TestCase
{
    /**
     * 2026-12-17 00:00 Europe/Kirov (UTC+3) — «сегодня 14-е» из условия:
     * минимальная дата ставки — через 2 дня.
     */
    private static function nowAt(string $date, string $time = '00:00:00'): int
    {
        return (new \DateTimeImmutable($date . ' ' . $time, new \DateTimeZone('Europe/Kirov')))->getTimestamp();
    }

    public function test_allowed_dates_start_two_days_ahead(): void
    {
        $service = new BetService(self::nowAt('2026-12-14'));
        $allowed = $service->allowedDates();

        self::assertSame('2026-12-16', $allowed['min']);
        self::assertSame('2026-12-19', $allowed['max']);
        self::assertFalse($service->isAllowedDate('2026-12-14'));
        self::assertFalse($service->isAllowedDate('2026-12-15'));
        self::assertTrue($service->isAllowedDate('2026-12-16'));
        self::assertTrue($service->isAllowedDate('2026-12-19'));
        self::assertFalse($service->isAllowedDate('2026-12-20'));
        self::assertFalse($service->isAllowedDate('not-a-date'));
    }

    public function test_minimum_distance_is_two_days(): void
    {
        self::assertSame(2, BetService::MIN_DAYS);
        self::assertSame(22, BetService::GRANT_UNITS);
    }

    public function test_today_and_shift_use_kirov_timezone(): void
    {
        // 2026-12-14 22:30 UTC — в Кирове уже 15-е
        $ts = (new \DateTimeImmutable('2026-12-14 22:30:00', new \DateTimeZone('UTC')))->getTimestamp();

        self::assertSame('2026-12-15', BetService::today($ts));
        self::assertSame('2026-12-17', BetService::dateShift('2026-12-15', 2));
        self::assertSame('2026-12-13', BetService::dateShift('2026-12-15', -2));
    }

    public function test_outcome_is_presence_of_date_in_forecast(): void
    {
        $list = [
            ['dt' => self::nowAt('2026-12-17', '00:00:00') + 0, 'main' => ['temp' => 4.0]],
            ['dt' => self::nowAt('2026-12-18', '12:00:00'), 'main' => ['temp' => 2.0]],
        ];

        $days = WeatherService::groupByDay($list, self::nowAt('2026-12-17'));

        self::assertCount(2, $days);
        self::assertSame('2026-12-17', $days[0]['date']);
    }
}
