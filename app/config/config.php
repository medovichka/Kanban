<?php

declare(strict_types=1);

/*
 * Секреты подключаются из окружения (.env в корне репозитория, см. .env.example).
 *
 *   APP_KEY        — ключ шифрования конфига, нужен, если в db есть enc:-значения
 *                    (php config/secret.php key / encrypt "значение")
 *   DB_DRIVER      — sqlite (по умолчанию) | pgsql | mysql
 *   DB_PATH        — путь к файлу для sqlite
 *   DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD — для серверных драйверов
 */
return [
    'app' => [
        'name' => 'Kanban',
    ],

    'db' => (static function (): array {
        $driver = getenv('DB_DRIVER') ?: 'sqlite';
        $settings = [
            'driver' => $driver,
            'prefix' => '',
        ];

        if ($driver === 'sqlite') {
            $settings['database'] = getenv('DB_PATH') ?: __DIR__ . '/../db/database.sqlite3';

            return $settings;
        }

        $settings['host'] = getenv('DB_HOST') ?: '127.0.0.1';
        $settings['port'] = (int) (getenv('DB_PORT') ?: ($driver === 'pgsql' ? 5432 : 3306));
        $settings['database'] = getenv('DB_DATABASE') ?: 'kanban';
        $settings['username'] = getenv('DB_USERNAME') ?: 'kanban';
        /*
         * Пароль можно держать только в зашифрованном виде:
         * php config/secret.php encrypt "пароль" → вставить строку enc:…
         * вместо getenv('DB_PASSWORD').
         */
        $settings['password'] = getenv('DB_PASSWORD') ?: '';

        return $settings;
    })(),

    'logging' => [
        'name'  => 'http',
        'level' => 'debug',
        'path'  => __DIR__ . '/../logs/app.log',
    ],

    'session' => [
        'driver'   => 'database',
        'lifetime' => 86400,
        'cookie'   => 'kanban_session',
    ],

    /*
     * Погода (OpenWeather). Без ключа интеграция просто выключена: страница
     * показывает сообщение, ставки недоступны, приложение остаётся рабочим.
     * OPENWEATHER_API_KEY хранится в окружении (можно зашифрованным — enc:).
     */
    'weather' => [
        'api_key' => getenv('OPENWEATHER_API_KEY') ?: '',
        'base_url' => getenv('OPENWEATHER_BASE_URL') ?: 'https://api.openweathermap.org',
        'timeout' => 10,
        'connect_timeout' => 5,
        'timezone' => 'Europe/Kirov',
        'lat' => 58.6035,
        'lon' => 49.6679,
    ],

    /*
     * Ставки на погоду. Каждый день пользователю начисляется daily_units
     * единиц валюты; ставка на день прогноза не раньше чем через min_days
     * дней (сегодня 14 → можно ставить на 16-е) и не дальше max_days.
     */
    'bets' => [
        'daily_units' => 22,
        'min_days' => 2,
        'max_days' => 5,
        'stake_min' => 1,
        'stake_max' => 100,
    ],

    'container' => [
        'lifetime' => 86400,
        'channel'  => 'app',
    ],

    'cron' => require __DIR__ . '/cron.php',
];
