<?php

declare(strict_types=1);

namespace App\Tests\Unit\Weather;

use App\Weather\OpenWeatherClient;
use App\Weather\WeatherApiException;
use App\Weather\WeatherService;
use PHPUnit\Framework\TestCase;

final class WeatherClientTest extends TestCase
{
    private const NOW = 1765929600; // 2025-12-17 00:00:00 UTC

    private static function client(callable $transport, string $key = 'test-key'): OpenWeatherClient
    {
        return new OpenWeatherClient($key, OpenWeatherClient::DEFAULT_BASE_URL, $transport);
    }

    public function test_request_builds_url_with_query_and_parses_json(): void
    {
        $seen = [];
        $client = self::client(static function (string $url, array $headers) use (&$seen): array {
            $seen[] = $url;

            return ['status' => 200, 'body' => json_encode(['list' => [['dt' => 1]]])];
        });

        $result = $client->forecast(58.6035, 49.6679);

        self::assertCount(1, $seen);
        self::assertStringContainsString('/data/2.5/forecast?', $seen[0]);
        self::assertStringContainsString('units=metric', $seen[0]);
        self::assertStringContainsString('appid=test-key', $seen[0]);
        self::assertSame([['dt' => 1]], $result['list']);
    }

    public function test_missing_key_raises_api_exception(): void
    {
        $client = self::client(static fn (): array => ['status' => 200, 'body' => '{}'], '');

        $this->expectException(WeatherApiException::class);
        $this->expectExceptionMessage('ключ');

        $client->forecast(1.0, 2.0);
    }

    public function test_http_error_is_wrapped(): void
    {
        $client = self::client(static fn (): array => ['status' => 401, 'body' => '{"cod":401}']);

        $this->expectException(WeatherApiException::class);
        $this->expectExceptionMessage('HTTP 401');

        $client->forecast(1.0, 2.0);
    }

    public function test_invalid_json_is_wrapped(): void
    {
        $client = self::client(static fn (): array => ['status' => 200, 'body' => 'not json']);

        $this->expectException(WeatherApiException::class);

        $client->forecast(1.0, 2.0);
    }

    public function test_empty_list_is_wrapped(): void
    {
        $client = self::client(static fn (): array => ['status' => 200, 'body' => '{"list":[]}']);

        $this->expectException(WeatherApiException::class);

        $client->forecast(1.0, 2.0);
    }

    public function test_transport_exception_is_wrapped(): void
    {
        $client = self::client(static function (): array {
            throw new \RuntimeException('connect timeout');
        });

        $this->expectException(WeatherApiException::class);
        $this->expectExceptionMessage('connect timeout');

        $client->forecast(1.0, 2.0);
    }

    public function test_group_by_day_aggregates_temps_and_filters_old_days(): void
    {
        $list = [
            ['dt' => self::NOW, 'main' => ['temp' => 5.0, 'humidity' => 80], 'weather' => [['description' => 'ясно', 'icon' => '01d']], 'wind' => ['speed' => 3.5]],
            ['dt' => self::NOW + 3 * 3600, 'main' => ['temp' => -2.0, 'humidity' => 70], 'weather' => [['description' => 'снег']]],
            ['dt' => self::NOW + 24 * 3600, 'main' => ['temp' => 10.0, 'humidity' => 60], 'weather' => [['description' => 'облачно']]],
            ['dt' => self::NOW - 24 * 3600, 'main' => ['temp' => 99.0]],
        ];

        $days = WeatherService::groupByDay($list, self::NOW);

        self::assertCount(2, $days);
        self::assertSame(date('Y-m-d', self::NOW), $days[0]['date']);
        self::assertEquals(-2.0, $days[0]['temp_min']);
        self::assertEquals(5.0, $days[0]['temp_max']);
        self::assertCount(2, $days[0]['items']);
        self::assertSame('ясно', $days[0]['items'][0]['description']);
        self::assertSame(3.5, $days[0]['items'][0]['wind']);
        self::assertEquals(10.0, $days[1]['temp_max']);
    }
}
