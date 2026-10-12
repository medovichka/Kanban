<?php

declare(strict_types=1);

namespace App\Database;

use App\Config;
use Illuminate\Database\Capsule\Manager as Capsule;

final class Connection
{
    /**
     * Без этих таблиц приложение не поднимется: без первых четырёх — доски,
     * без сессий — авторизация, без cron_runs — планировщик.
     */
    private const REQUIRED_TABLES = ['users', 'boards', 'columns', 'cards', 'sessions', 'session_data', 'cron_runs'];

    private static ?Capsule $capsule = null;

    public static function boot(array $settings): Capsule
    {
        if (self::$capsule !== null) {
            return self::$capsule;
        }

        $driver = (string) ($settings['driver'] ?? Config::get('db.driver', 'sqlite'));

        $capsule = new Capsule();
        $capsule->addConnection([
            'driver' => $driver,
            'database' => (string) ($settings['database'] ?? Config::get('db.database', '')),
            'prefix' => (string) ($settings['prefix'] ?? Config::get('db.prefix', '')),
            'foreign_key_constraints' => true,
            ...self::serverSettings($settings),
        ]);

        $capsule->setAsGlobal();
        $capsule->bootEloquent();

        if ($driver === 'sqlite') {
            $pdo = $capsule->getConnection()->getPdo();
            $pdo->exec('PRAGMA foreign_keys = ON;');
            $pdo->exec('PRAGMA busy_timeout = 5000;');
            $pdo->exec('PRAGMA journal_mode = WAL;');
        }

        return self::$capsule = $capsule;
    }

    /**
     * Настройки серверного драйвера (pgsql/mysql) берутся из конфига — в том
     * числе из зашифрованных enc:-значений, они расшифрованы в Config::load().
     * Для sqlite этих ключей нет: Laravel без host ждёт файл, а с пустым host
     * ушёл бы в бесконечные попытки подключиться.
     */
    private static function serverSettings(array $settings): array
    {
        $result = [];

        foreach (['host', 'port', 'username', 'password', 'charset', 'sslmode'] as $key) {
            if (isset($settings[$key]) && $settings[$key] !== '') {
                $result[$key] = $settings[$key];
            }
        }

        return $result;
    }

    public static function capsule(): Capsule
    {
        return self::$capsule ?? throw new \RuntimeException('Соединение с БД не инициализировано. Вызовите Connection::boot().');
    }

    public static function check(): array
    {
        try {
            self::capsule()->getConnection()->getPdo()->query('SELECT 1');

            foreach (self::REQUIRED_TABLES as $table) {
                if (!self::capsule()->getConnection()->getSchemaBuilder()->hasTable($table)) {
                    return ['ok' => false, 'error' => 'Не мигрирована схема: нет таблицы ' . $table];
                }
            }

            return ['ok' => true, 'error' => null];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }
}
