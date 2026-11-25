<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

// Тестовые классы (DatabaseTestCase) не входят в PSR-4 App\ → src/:
// они живут вне приложения и не должны уезжать в продакшен.
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\Tests\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

    if (is_file($file)) {
        require $file;
    }
});

if (!ini_get('date.timezone')) {
    date_default_timezone_set('Europe/Moscow');
}
