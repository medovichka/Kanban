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

    'container' => [
        'lifetime' => 86400,
        'channel'  => 'app',
    ],

    'cron' => require __DIR__ . '/cron.php',
];
