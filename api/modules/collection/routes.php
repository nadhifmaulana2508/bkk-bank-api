<?php
declare(strict_types=1);

require_once __DIR__ . '/controllers/CollectionPortfolioController.php';
require_once dirname(__DIR__, 2) . '/global/auth/RequireAppMiddleware.php';
require_once dirname(__DIR__, 2) . '/global/auth/RequireUserMiddleware.php';

return static function (ApiRouter $router): void {
    $middleware = [
        [RequireAppMiddleware::class, 'handleRegisteredApplication'],
        [RequireUserMiddleware::class, 'handle'],
    ];

    $router->get(
        '/api/v1/visitin/collection/{segment}/summary',
        [CollectionPortfolioController::class, 'summary'],
        $middleware
    );
    $router->get(
        '/api/v1/visitin/collection/{segment}/debiturs',
        [CollectionPortfolioController::class, 'index'],
        $middleware
    );
    $router->get(
        '/api/v1/visitin/collection/{segment}/debiturs/{kode_kantor}/{no_rekening}',
        [CollectionPortfolioController::class, 'detail'],
        $middleware
    );
};
