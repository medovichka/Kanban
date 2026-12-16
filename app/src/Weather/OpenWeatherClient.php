<?php

declare(strict_types=1);

namespace App\Weather;

use App\Config;

/**
 * API-клиент OpenWeatherMap.
 *
 * Клиент знает только про HTTP: ключ, координаты и endpoint берутся из
 * конфига (weather.*), параметры запроса кодируются кодировщиком, ответ
 * проверяется и превращается в массив. Любая ошибка (сеть, таймаут, 4xx/5xx,
 * невалидный JSON) — исключение WeatherApiException: вызывающий код решает,
 * показать ли его пользователю и залогировать ли.
 *
 * Транспорт внедряется через callable и подменяется в тестах, поэтому
 * юнит-тесты не ходят в сеть и не зависят от наличия ключа.
 */
final class OpenWeatherClient
{
    public const DEFAULT_BASE_URL = 'https://api.openweathermap.org';

    private const CONNECT_TIMEOUT = 5;

    private const TIMEOUT = 10;

    /** @var callable(string, array<string, string>): array{status: int, body: string} */
    private $transport;

    public function __construct(
        private readonly string $apiKey,
        private readonly string $baseUrl = self::DEFAULT_BASE_URL,
        ?callable $transport = null,
        private readonly int $timeout = self::TIMEOUT,
        private readonly int $connectTimeout = self::CONNECT_TIMEOUT,
    ) {
        $this->transport = $transport ?? $this->defaultTransport(...);
    }

    public static function fromConfig(): self
    {
        return new self(
            (string) Config::get('weather.api_key', ''),
            (string) Config::get('weather.base_url', self::DEFAULT_BASE_URL),
            null,
            (int) Config::get('weather.timeout', self::TIMEOUT),
            (int) Config::get('weather.connect_timeout', self::CONNECT_TIMEOUT),
        );
    }

    public function isConfigured(): bool
    {
        return trim($this->apiKey) !== '';
    }

    /**
     * Почасовая (с шагом 3 часа) сводка на завтра и послезавтра.
     *
     * В ответе OpenWeather `list` — это записи с шагом 3 часа на 5 дней;
     * `city` — описание города (название, время смещения). Возвращаем сырые
     * массивы: разбор по дням — задача WeatherService, а клиент остаётся
     * тонким и легко тестируемым.
     *
     * @return array{list: list<array<string, mixed>>, city: array<string, mixed>}
     */
    public function forecast(float $lat, float $lon): array
    {
        $payload = $this->request('/data/2.5/forecast', [
            'lat' => (string) $lat,
            'lon' => (string) $lon,
            'appid' => $this->apiKey,
            'units' => 'metric',
            'lang' => 'ru',
        ]);

        $list = $payload['list'] ?? null;

        if (!is_array($list) || $list === []) {
            throw new WeatherApiException('Ответ погоды пуст: нет списка прогнозов.');
        }

        return [
            'list' => array_values($list),
            'city' => is_array($payload['city'] ?? null) ? $payload['city'] : [],
        ];
    }

    /**
     * @param array<string, string> $query
     *
     * @return array<string, mixed>
     */
    public function request(string $path, array $query): array
    {
        if (!$this->isConfigured()) {
            throw new WeatherApiException('Не задан ключ OpenWeather: weather.api_key.');
        }

        $url = rtrim($this->baseUrl, '/') . $path . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        try {
            $response = ($this->transport)($url, [
                'Accept' => 'application/json',
                'User-Agent' => 'kanban-weather/1.0',
            ]);
        } catch (\Throwable $e) {
            throw new WeatherApiException('OpenWeather недоступен: ' . $e->getMessage(), 0, $e);
        }

        $status = (int) ($response['status'] ?? 0);
        $body = (string) ($response['body'] ?? '');

        if ($status < 200 || $status >= 300) {
            throw new WeatherApiException(sprintf('OpenWeather вернул HTTP %d.', $status), $status);
        }

        $decoded = json_decode($body, true);

        if (!is_array($decoded)) {
            throw new WeatherApiException('OpenWeather вернул невалидный JSON.');
        }

        return $decoded;
    }

    /**
     * HTTP-запрос через cURL (расширение curl есть в образе php).
     *
     * @param array<string, string> $headers
     *
     * @return array{status: int, body: string}
     */
    private function defaultTransport(string $url, array $headers = []): array
    {
        if (!function_exists('curl_init')) {
            throw new WeatherApiException('Расширение curl не установлено.');
        }

        $curl = curl_init($url);

        if ($curl === false) {
            throw new WeatherApiException('Не удалось инициализировать cURL.');
        }

        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeout,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_HTTPHEADER => $this->formatHeaders($headers),
            CURLOPT_USERAGENT => 'kanban-weather/1.0',
        ]);

        $body = curl_exec($curl);
        $error = curl_error($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);

        if ($body === false) {
            throw new WeatherApiException('cURL: ' . $error);
        }

        return ['status' => $status, 'body' => (string) $body];
    }

    /**
     * @param array<string, string> $headers
     *
     * @return list<string>
     */
    private function formatHeaders(array $headers): array
    {
        $result = [];

        foreach ($headers as $name => $value) {
            $result[] = $name . ': ' . $value;
        }

        return $result;
    }
}
