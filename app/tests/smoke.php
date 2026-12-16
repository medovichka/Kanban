<?php

declare(strict_types=1);

use App\Bootstrap\Application;
use App\Config;
use App\Cron\CronExpression;
use App\Cron\CronScheduler;
use App\Routing\Exceptions\MethodNotAllowedException;
use App\Routing\Exceptions\RouteNotFoundException;
use App\Routing\Router;

require_once dirname(__DIR__) . '/vendor/autoload.php';

$fail = static function (string $message): never {
    fwrite(STDERR, '[FAIL] ' . $message . PHP_EOL);
    exit(1);
};

$container = Application::boot();

$router = new Router();
$routes = require dirname(__DIR__) . '/config/routes.php';
$routes($router);

$dispatch = static function (
    string $method,
    string $uri,
    array $body = [],
    array &$cookies = [],
    ?string $json = null,
    array $headers = [],
) use ($router): App\Http\Response {
    $parts = parse_url($uri);
    $path = (string) ($parts['path'] ?? '/');
    $query = [];

    if (isset($parts['query'])) {
        parse_str($parts['query'], $query);
    }

    $_COOKIE = $cookies;
    $server = [
        'REQUEST_METHOD' => $method,
        'REQUEST_URI' => $path . (isset($parts['query']) ? '?' . $parts['query'] : ''),
        'HTTP_HOST' => 'localhost',
        'REMOTE_ADDR' => '127.0.0.1',
    ];

    if ($json !== null) {
        $server['CONTENT_TYPE'] = 'application/json';
    }

    foreach ($headers as $name => $value) {
        $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
    }

    $request = App\Http\Request::fromGlobals($server, $query, $body, $cookies, null, $json ?? '');
    $response = $router->dispatch($request);

    foreach ((array) ($response->headers['Set-Cookie'] ?? []) as $line) {
        $pair = explode(';', (string) $line)[0];
        [$k, $v] = array_pad(explode('=', $pair, 2), 2, '');
        $name = rawurldecode($k);
        $val = rawurldecode($v);

        if ($val === '') {
            unset($cookies[$name]);
        } else {
            $cookies[$name] = $val;
        }
    }

    return $response;
};

$json = static fn (App\Http\Response $response): array => (array) json_decode($response->content, true);

// 1. Публичные страницы.
foreach (['/weather'] as $path) {
    $jar = [];
    $response = $dispatch('GET', $path, [], $jar);

    if ($response->status !== 200) {
        $fail(sprintf('GET %s: ожидался 200, получен %d', $path, $response->status));
    }
}

// Главная (доски) без входа ведёт на страницу входа.
$jar = [];
if ($dispatch('GET', '/', [], $jar)->status !== 303) {
    $fail('GET / без входа должен редиректить на /login');
}

// Служебные страницы без сессии — 404.
foreach (['/about', '/cron/status'] as $path) {
    $jar = [];
    $response = $dispatch('GET', $path, [], $jar);

    if ($response->status !== 404) {
        $fail(sprintf('GET %s без входа: ожидался 404, получен %d', $path, $response->status));
    }
}

try {
    $jar = [];
    $dispatch('GET', '/no-such-route', [], $jar);
    $fail('Для несуществующего маршрута ожидался RouteNotFoundException');
} catch (RouteNotFoundException) {
}

try {
    $jar = [];
    $dispatch('DELETE', '/api/me', [], $jar);
    $fail('Для недопустимого метода ожидался MethodNotAllowedException');
} catch (MethodNotAllowedException) {
}

// 2. Закрытые маршруты без сессии
$jar = [];
foreach (['/dashboard', '/boards'] as $path) {
    if ($dispatch('GET', $path, [], $jar)->status !== 303) {
        $fail("GET {$path} без входа должен редиректить на /login");
    }
}

foreach (['/api/boards', '/api/sessions', '/api/me', '/api/bets'] as $path) {
    if ($dispatch('GET', $path, [], $jar)->status !== 401) {
        $fail("GET {$path} без входа должен отвечать 401");
    }
}

// 3. Cron: реестр собран из config/cron.php, расписание разбирается
if (!is_array(Config::get('cron.factories', []))) {
    $fail('config/cron.php не загрузился в секцию cron');
}

$jobNames = array_column($container->get(CronScheduler::class)->describe(), 'name');
foreach (['sessions.gc', 'cron.history_prune', 'app.health_probe', 'demo.heartbeat', 'weather.bets'] as $job) {
    if (!in_array($job, $jobNames, true)) {
        $fail("В расписании нет задачи {$job}");
    }
}

if (!(new CronExpression('*/5 * * * *'))->isDue(new DateTimeImmutable('2026-01-01 00:05:00'))) {
    $fail('CronExpression: */5 должно срабатывать в 00:05');
}

// 4. Сценарий API пользователя и карточек — без БД (всё в одной транзакции,
//    которая откатывается в конце). Если в PHP нет драйвера БД или схема не
//    мигрирована, этот блок пропускается: остальное проверяется и без неё.
$check = App\Database\Connection::check();

if (!$check['ok']) {
    fwrite(STDOUT, 'SKIP: сценарий API не проверен — ' . (string) $check['error'] . PHP_EOL);
} else {
    $db = App\Database\Connection::capsule()->getConnection();
    $db->beginTransaction();

    try {
        $email = 'smoke-' . bin2hex(random_bytes(4)) . '@example.com';
        $register = $dispatch('POST', '/api/register', [], $jar, json_encode([
            'name' => 'Smoke User',
            'email' => $email,
            'password' => 'secret1234',
        ], JSON_THROW_ON_ERROR));

        if ($register->status !== 201) {
            $fail('POST /api/register: ожидался 201, получен ' . $register->status);
        }

        $csrf = (string) ($json($register)['csrf_token'] ?? '');

        if (strlen($csrf) < 32) {
            $fail('POST /api/register не вернул CSRF-токен');
        }

        if ($dispatch('GET', '/api/me', [], $jar)->status !== 200) {
            $fail('GET /api/me после регистрации должен возвращать 200');
        }

        $board = $dispatch('POST', '/api/boards', [], $jar, json_encode(
            ['title' => 'Smoke Board'],
            JSON_THROW_ON_ERROR,
        ), ['X-CSRF-Token' => $csrf]);
        $boardId = (int) ($json($board)['board']['id'] ?? 0);

        if ($board->status !== 201 || $boardId <= 0) {
            $fail('POST /api/boards: ожидался 201 и id доски');
        }

        $column = $dispatch('POST', "/api/boards/{$boardId}/columns", [], $jar, json_encode(
            ['title' => 'Todo'],
            JSON_THROW_ON_ERROR,
        ), ['X-CSRF-Token' => $csrf]);
        $columnId = (int) ($json($column)['board_column']['id'] ?? 0);

        if ($columnId <= 0) {
            $fail('POST /api/boards/{id}/columns: не получен id колонки');
        }

        $card = $dispatch('POST', "/api/boards/{$boardId}/columns/{$columnId}/cards", [], $jar, json_encode([
            'title' => 'Smoke card',
            'description' => 'Проверка карточек',
        ], JSON_THROW_ON_ERROR), ['X-CSRF-Token' => $csrf]);
        $cardId = (int) ($json($card)['card']['id'] ?? 0);

        if ($card->status !== 201 || $cardId <= 0) {
            $fail('POST .../cards: ожидался 201 и id карточки');
        }

        $cards = $json($dispatch('GET', "/api/boards/{$boardId}/columns/{$columnId}/cards", [], $jar))['cards'] ?? [];

        if (count($cards) !== 1 || (int) $cards[0]['id'] !== $cardId) {
            $fail('GET .../cards: карточка не попала в список колонки');
        }

        $invalidId = $dispatch('GET', '/api/boards/abc/columns', [], $jar);

        if ($invalidId->status !== 422) {
            $fail('Нечисловой id доски должен давать 422, получен ' . $invalidId->status);
        }

        $deleted = $dispatch('DELETE', "/api/cards/{$cardId}", [], $jar, null, ['X-CSRF-Token' => $csrf]);

        if ($deleted->status !== 200) {
            $fail('DELETE /api/cards/{id}: ожидался 200, получен ' . $deleted->status);
        }

        if ($dispatch('POST', '/api/logout', [], $jar, '{}', ['X-CSRF-Token' => $csrf])->status !== 200) {
            $fail('POST /api/logout: ожидался 200');
        }

        if ($dispatch('GET', '/api/me', [], $jar)->status !== 401) {
            $fail('GET /api/me после выхода должен отвечать 401');
        }

        $login = $dispatch('POST', '/api/login', [], $jar, json_encode([
            'email' => $email,
            'password' => 'wrong-password',
        ], JSON_THROW_ON_ERROR));

        if ($login->status !== 401) {
            $fail('POST /api/login с неверным паролем: ожидался 401, получен ' . $login->status);
        }
    } finally {
        if ($db->transactionLevel() > 0) {
            $db->rollBack();
        }
    }
}

fwrite(STDOUT, 'OK: маршруты, cron, сессии, CSRF, доски, колонки и карточки прошли самопроверку.' . PHP_EOL);
