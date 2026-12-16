<?php

declare(strict_types=1);

namespace App\Weather;

use App\Config;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Погода Кирова: запрос в OpenWeather, разбор прогноза по дням и кэш.
 *
 * Правила приложения намеренно не внутри контроллера: контроллер и API
 * получают готовые структуры (дни, локальную дату), а сервис можно
 * проверить юнит-тестами с подставным клиентом.
 */
final class WeatherService
{
    public const CITY = 'Киров';

    /** «в Кирове», а не «в Киров» */
    public const CITY_LOCATIVE = 'Кирове';

    public const TIMEZONE = 'Europe/Kirov';

    /** Кэш на сутки: к OpenWeather ходим раз в день, страницы не ждут сеть. */
    private const CACHE_TTL = 86400;

    /** @var array<string, array<string, mixed>> */
    private array $cache = [];

    private array $cacheAt = [];

    /** Файл с последним прогнозом: переживает перезапуск воркера и не тормозит страницы. */
    private const CACHE_FILE = 'cache/weather.json';

    public function __construct(
        private readonly OpenWeatherClient $client,
        private readonly string $timezone = self::TIMEZONE,
        private readonly ?int $now = null,
    ) {
    }

    public static function fromConfig(): self
    {
        return new self(
            OpenWeatherClient::fromConfig(),
            (string) Config::get('weather.timezone', self::TIMEZONE),
        );
    }

    public function isConfigured(): bool
    {
        return $this->client->isConfigured();
    }

    /**
     * Прогноз по дням, начиная с сегодняшнего (включительно).
     *
     * @return array{updated_at: int, days: list<array<string, mixed>>}
     */
    public function forecast(): array
    {
        $key = 'default';
        $now = $this->now ?? time();

        if (isset($this->cache[$key], $this->cacheAt[$key]) && $now - $this->cacheAt[$key] < self::CACHE_TTL) {
            return $this->cache[$key];
        }

        $cached = $this->readFileCache($now);
        if ($cached !== null) {
            $this->cache[$key] = $cached;
            $this->cacheAt[$key] = (int) $cached['updated_at'];

            return $cached;
        }

        $raw = $this->client->forecast(
            (float) Config::get('weather.lat', 58.6035),
            (float) Config::get('weather.lon', 49.6679),
        );

        $result = [
            'updated_at' => $now,
            'days' => self::groupByDay($raw['list'], $now, $this->timezone),
        ];

        $this->cache[$key] = $result;
        $this->cacheAt[$key] = $now;
        $this->writeFileCache($result);

        return $result;
    }

    /**
     * Разложить записи OpenWeather (шаг 3 часа) по календарным дням.
     *
     * @param list<array<string, mixed>> $list
     *
     * @return list<array<string, mixed>>
     */
    public static function groupByDay(array $list, int $now, string $timezone = self::TIMEZONE): array
    {
        $days = self::groupAllByDay($list, $timezone);
        $zone = new DateTimeZone($timezone);

        return self::onlyFromToday($days, $now, $zone);
    }

    /**
     * Все дни из ответа как есть (для полоски «вчера/сегодня/завтра»).
     *
     * @param list<array<string, mixed>> $list
     *
     * @return list<array<string, mixed>>
     */
    public static function groupAllByDay(array $list, string $timezone = self::TIMEZONE): array
    {
        $zone = new DateTimeZone($timezone);
        $days = [];

        foreach ($list as $item) {
            if (!is_array($item)) {
                continue;
            }

            $ts = isset($item['dt']) ? (int) $item['dt'] : 0;

            if ($ts <= 0) {
                continue;
            }

            $date = (new DateTimeImmutable('@' . $ts))->setTimezone($zone)->format('Y-m-d');
            $days[$date] ??= [
                'date' => $date,
                'items' => [],
            ];
            $days[$date]['items'][] = self::normalizeItem($item, $zone);
        }

        ksort($days);

        $result = [];

        foreach ($days as $day) {
            $items = $day['items'];
            $temps = array_column($items, 'temp');
            $result[] = [
                'date' => $day['date'],
                'temp_min' => $temps === [] ? null : min($temps),
                'temp_max' => $temps === [] ? null : max($temps),
                'temps' => $temps,
                'items' => $items,
            ];
        }

        return $result;
    }

    /**
     * Оставить только сегодня и следующие дни — «вчерашние» часы из ответа
     * OpenWeather на общую страницу не нужны.
     *
     * @param list<array<string, mixed>> $days
     *
     * @return list<array<string, mixed>>
     */
    private static function onlyFromToday(array $days, int $now, DateTimeZone $zone): array
    {
        $today = (new DateTimeImmutable('@' . $now))->setTimezone($zone)->format('Y-m-d');

        return array_values(array_filter(
            $days,
            static fn (array $day): bool => $day['date'] >= $today,
        ));
    }

    /**
     * @param array<string, mixed> $item
     *
     * @return array<string, mixed>
     */
    private static function normalizeItem(array $item, DateTimeZone $zone): array
    {
        $temperature = $item['main']['temp'] ?? null;
        $humidity = $item['main']['humidity'] ?? null;
        $weather = $item['weather'][0] ?? [];
        $wind = $item['wind']['speed'] ?? null;

        return [
            'dt' => (int) ($item['dt'] ?? 0),
            'time' => (new DateTimeImmutable('@' . (int) ($item['dt'] ?? 0)))->setTimezone($zone)->format('H:i'),
            'temp' => is_numeric($temperature) ? round((float) $temperature, 1) : null,
            'humidity' => is_numeric($humidity) ? (int) $humidity : null,
            'wind' => is_numeric($wind) ? round((float) $wind, 1) : null,
            'description' => isset($weather['description']) ? (string) $weather['description'] : '',
            'icon' => isset($weather['icon']) ? (string) $weather['icon'] : '',
        ];
    }

    /**
     * Конкретный день прогноза (Y-m-d) — для проверки ставок.
     */
    public function dayFor(string $date): ?array
    {
        foreach ($this->forecast()['days'] as $day) {
            if ($day['date'] === $date) {
                return $day;
            }
        }

        return null;
    }

    /**
     * Дневная температура словами: «от -8 до -7 °C», «около -5 °C»,
     * «от 1 до 3 °C».
     */
    public static function temperatureRange(float $min, float $max): string
    {
        $minRounded = (int) round($min);
        $maxRounded = (int) round($max);

        if ($minRounded === $maxRounded) {
            return sprintf('около %d °C', $minRounded);
        }

        return sprintf('от %d до %d °C', $minRounded, $maxRounded);
    }

    private function cacheFile(): string
    {
        return dirname(__DIR__, 2) . '/' . self::CACHE_FILE;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readFileCache(int $now): ?array
    {
        $file = $this->cacheFile();

        if (!is_file($file)) {
            return null;
        }

        $data = json_decode((string) @file_get_contents($file), true);

        if (!is_array($data) || !isset($data['updated_at'], $data['days'])) {
            return null;
        }

        if ($now - (int) $data['updated_at'] >= self::CACHE_TTL) {
            return null;
        }

        return $data;
    }

    private function writeFileCache(array $result): void
    {
        $file = $this->cacheFile();
        $dir = dirname($file);

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        @file_put_contents($file, json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }

}
