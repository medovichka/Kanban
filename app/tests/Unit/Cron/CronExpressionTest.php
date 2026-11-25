<?php

declare(strict_types=1);

namespace App\Tests\Unit\Cron;

use App\Cron\CronExpression;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CronExpressionTest extends TestCase
{
    #[DataProvider('dueCases')]
    public function test_expression_matches_expected_minute(string $expression, string $now, bool $expected): void
    {
        $due = (new CronExpression($expression))->isDue(new \DateTimeImmutable($now));

        self::assertSame($expected, $due);
    }

    public static function dueCases(): array
    {
        return [
            'каждую минуту срабатывает всегда' => ['* * * * *', '2026-01-01 00:00:00', true],
            'шаг 5: минута 5 подходит' => ['*/5 * * * *', '2026-01-01 00:05:00', true],
            'шаг 5: минута 7 не подходит' => ['*/5 * * * *', '2026-01-01 00:07:00', false],
            'диапазон: час внутри' => ['0 9-18 * * *', '2026-01-01 12:00:00', true],
            'диапазон: час снаружи' => ['0 9-18 * * *', '2026-01-01 20:00:00', false],
            'перечисление: минута из списка' => ['0,30 * * * *', '2026-01-01 10:30:00', true],
            'перечисление: минута не из списка' => ['0,30 * * * *', '2026-01-01 10:15:00', false],
            'ночной запуск' => ['0 3 * * *', '2026-01-01 03:00:00', true],
            'ночной запуск: дневное время не подходит' => ['0 3 * * *', '2026-01-01 03:05:00', false],
        ];
    }

    public function test_next_run_is_strictly_later_than_now(): void
    {
        $now = new \DateTimeImmutable('2026-01-01 00:00:30');
        $next = (new CronExpression('*/10 * * * *'))->nextRun($now);

        self::assertSame('2026-01-01 00:10:00', $next->format('Y-m-d H:i:s'));
    }

    public function test_invalid_expression_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new CronExpression('* * *');
    }
}
