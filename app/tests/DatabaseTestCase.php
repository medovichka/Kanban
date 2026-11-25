<?php

declare(strict_types=1);

namespace App\Tests;

use App\Config;
use App\Database\Connection;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Тестам нужна рабочая БД. По умолчанию берётся тот же файл, что и у
 * приложения, но всё, что пишет тест, откатывается в tearDown().
 * Чтобы не трогать рабочие данные, можно указать отдельный файл:
 *
 *   DB_PATH=/tmp/kanban-test.sqlite3 php bin/console migrate
 *   DB_PATH=/tmp/kanban-test.sqlite3 vendor/bin/phpunit
 *
 * Если БД или схема недоступны (например, в PHP нет pdo_sqlite), тесты
 * пропускаются: это окружение, а не ошибка в коде.
 */
abstract class DatabaseTestCase extends TestCase
{
    /**
     * Connection и Config — синглтоны на весь процесс, поэтому setUp()
     * идёт один раз. Между тестами состояние изолирует транзакция:
     * тест, который начал транзакцию (или скатил её раньше), остаётся
     * один — rollback в tearDown() вызывается только для открытой.
     */
    protected function setUp(): void
    {
        if (getenv('DB_PATH') === false) {
            putenv('DB_PATH=' . dirname(__DIR__) . '/db/database.sqlite3');
        }

        try {
            Config::load(dirname(__DIR__) . '/config/config.php');
        } catch (Throwable $e) {
            self::markTestSkipped('Конфиг не загрузился: ' . $e->getMessage());
        }

        try {
            Connection::boot((array) Config::get('db', []));
        } catch (Throwable $e) {
            self::markTestSkipped('БД недоступна: ' . $e->getMessage());
        }

        $check = Connection::check();

        if (!$check['ok']) {
            self::markTestSkipped('Схема не готова: ' . (string) $check['error']);
        }

        Connection::capsule()->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $connection = Connection::capsule()->getConnection();

        while ($connection->transactionLevel() > 0) {
            $connection->rollBack();
        }
    }
}
