<?php

declare(strict_types=1);

use App\Http\Controllers\Api\BoardController;
use App\Http\Controllers\Api\CronController;
use App\Http\Controllers\Api\SessionController;
use App\Http\Controllers\Api\StatusController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\BoardsPageController;
use App\Http\Controllers\CronPanelController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FrontendController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PagesController;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\VerifyCsrfToken;
use App\Routing\Router;

return static function (Router $router): void {
    $router->add(['GET'], '/', HomeController::class, ['name' => 'home']);
    $router->add(['GET'], '/about', PagesController::class, ['name' => 'about']);
    $router->add(['GET'], '/cron/status', CronPanelController::class, ['name' => 'cron.panel']);

    $router->add(['GET'], '/register', FrontendController::class, [
        'name' => 'register.form',
        'action' => 'register',
    ]);

    $router->add(['POST'], '/register', FrontendController::class, [
        'name' => 'register.store',
        'action' => 'register',
        'middleware' => [VerifyCsrfToken::class],
    ]);

    $router->add(['GET'], '/login', FrontendController::class, [
        'name' => 'login.form',
        'action' => 'login',
    ]);
    $router->add(['POST'], '/login', FrontendController::class, [
        'name' => 'login.store',
        'action' => 'login',
        'middleware' => [VerifyCsrfToken::class],
    ]);

    $router->add(['POST'], '/logout', FrontendController::class, [
        'name' => 'logout',
        'action' => 'logout',
        'middleware' => [VerifyCsrfToken::class],
    ]);

    $router->add(['GET'], '/dashboard', DashboardController::class, [
        'name' => 'dashboard',
        'middleware' => [Authenticate::class],
    ]);
    $router->add(['POST'], '/dashboard', DashboardController::class, [
        'name' => 'dashboard.logout_others',
        'middleware' => [Authenticate::class],
    ]);

    $router->add(['GET'], '/boards', BoardsPageController::class, [
        'name' => 'boards.page',
        'middleware' => [Authenticate::class],
    ]);

    $router->group(['prefix' => '/api', 'name' => 'api.'], static function (Router $router): void {
        $router->add(['GET'], '/status', StatusController::class, ['name' => 'status']);
        $router->add(['GET'], '/cron', CronController::class, ['name' => 'cron']);
        $router->add(['GET'], '/me', SessionController::class, ['name' => 'me']);

        $router->add(['POST'], '/register', UserController::class, [
            'name' => 'register',
            'action' => 'register',
        ]);
        $router->add(['POST'], '/login', UserController::class, [
            'name' => 'login',
            'action' => 'login',
        ]);
    });

    $router->group([
        'prefix' => '/api',
        'middleware' => [Authenticate::class],
        'name' => 'api.',
    ], static function (Router $router): void {
        $router->add(['POST'], '/logout', UserController::class, [
            'name' => 'logout',
            'action' => 'logout',
        ]);

        $router->add(['GET'], '/sessions', SessionController::class, ['name' => 'sessions.index']);
        $router->add(['DELETE'], '/sessions/{id}', SessionController::class, ['name' => 'sessions.destroy']);
        $router->add(['POST'], '/sessions/destroy-all', SessionController::class, ['name' => 'sessions.destroy_all']);

        $router->add(['GET'], '/boards', BoardController::class, [
            'name' => 'boards.index',
            'action' => 'boards',
        ]);
        $router->add(['GET'], '/boards/{boardId}/columns', BoardController::class, [
            'name' => 'boards.columns.index',
            'action' => 'boardColumns',
        ]);
        $router->add(['GET'], '/boards/{boardId}/columns/{columnId}/cards', BoardController::class, [
            'name' => 'boards.cards.index',
            'action' => 'cards',
        ]);

        $router->group(['middleware' => [VerifyCsrfToken::class]], static function (Router $router): void {
            $router->add(['POST'], '/boards', BoardController::class, [
                'name' => 'boards.store',
                'action' => 'createBoard',
            ]);
            $router->add(['POST'], '/boards/{boardId}', BoardController::class, [
                'name' => 'boards.update',
                'action' => 'editBoard',
            ]);
            $router->add(['DELETE'], '/boards/{boardId}', BoardController::class, [
                'name' => 'boards.destroy',
                'action' => 'deleteBoard',
            ]);
            $router->add(['POST'], '/boards/{boardId}/delete', BoardController::class, [
                'name' => 'boards.destroy_legacy',
                'action' => 'deleteBoard',
            ]);
            $router->add(['POST'], '/boards/{boardId}/columns/positions', BoardController::class, [
                'name' => 'boards.columns.positions',
                'action' => 'newOrdinalPositions',
            ]);
            $router->add(['POST'], '/boards/{boardId}/columns', BoardController::class, [
                'name' => 'boards.columns.store',
                'action' => 'createBoardColumn',
            ]);
            $router->add(['POST'], '/boards/{boardId}/columns/{columnId}', BoardController::class, [
                'name' => 'boards.columns.update',
                'action' => 'editBoardColumn',
            ]);
            $router->add(['DELETE'], '/boards/{boardId}/columns/{columnId}', BoardController::class, [
                'name' => 'boards.columns.destroy',
                'action' => 'deleteBoardColumn',
            ]);
            $router->add(['POST'], '/boards/{boardId}/columns/{columnId}/delete', BoardController::class, [
                'name' => 'boards.columns.destroy_legacy',
                'action' => 'deleteBoardColumn',
            ]);
            $router->add(['POST'], '/boards/{boardId}/columns/{columnId}/cards', BoardController::class, [
                'name' => 'boards.cards.store',
                'action' => 'createCard',
            ]);
            $router->add(['POST'], '/cards/{cardId}', BoardController::class, [
                'name' => 'cards.update',
                'action' => 'editCard',
            ]);
            $router->add(['DELETE'], '/cards/{cardId}', BoardController::class, [
                'name' => 'cards.destroy',
                'action' => 'deleteCard',
            ]);
            $router->add(['POST'], '/cards/{cardId}/move', BoardController::class, [
                'name' => 'cards.move',
                'action' => 'moveCard',
            ]);
        });
    });
};
