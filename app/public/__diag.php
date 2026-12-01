<?php
ini_set('display_errors', '1');
error_reporting(E_ALL);
header('Content-Type: text/plain; charset=utf-8');
register_shutdown_function(function () {
    $err = error_get_last();
    if ($err !== null) { echo "\nSHUTDOWN: " . $err['message'] . " in " . $err['file'] . ':' . $err['line']; }
});
require __DIR__ . '/../vendor/autoload.php';
function call2(string $method, string $path, array $body, array $cookies, ?string $json = null): array
{
    $_SERVER = ['REQUEST_METHOD' => $method, 'REQUEST_URI' => $path, 'HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '127.0.0.1'];
    if ($json !== null) { $_SERVER['CONTENT_TYPE'] = 'application/json'; }
    $request = App\Http\Request::fromGlobals($_SERVER, [], $body, $cookies, null, $json ?? '');
    $router = new App\Routing\Router();
    $routes = require __DIR__ . '/../config/routes.php';
    $routes($router);
    $response = $router->dispatch($request);
    $jar = $cookies;
    foreach ((array) ($response->headers['Set-Cookie'] ?? []) as $line) {
        $pair = explode(';', (string) $line)[0];
        $parts = explode('=', $pair, 2);
        $jar[urldecode($parts[0])] = urldecode($parts[1] ?? '');
    }
    return [$response->status, $response->content, $jar];
}
try {
    App\Bootstrap\Application::boot();
    $step = $_GET['step'] ?? '1';
    if ($step === '1') {
        [$s, $html, $jar] = call2('GET', '/register', [], []);
        preg_match('/name="_csrf" value="([^"]+)"/', $html, $m);
        echo "register page: $s\n";
        echo "cookie: " . json_encode($jar) . "\n";
        echo "csrf prefix: " . substr($m[1] ?? '', 0, 8) . "\n";
    }
} catch (Throwable $e) {
    echo "\nTHROW: " . get_class($e) . ': ' . $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine();
}
