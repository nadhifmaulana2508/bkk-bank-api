<?php
declare(strict_types=1);

require_once __DIR__ . '/controllers/AmountCallPhController.php';
require_once dirname(__DIR__, 2) . '/global/auth/RequireAppMiddleware.php';

return static function (ApiRouter $router): void {
    $router->post(
        '/amount-call-ph/',
        [AmountCallPhController::class, 'index'],
        [[RequireAppMiddleware::class, 'handleRegisteredApplication']]
    );
    $router->post(
        '/rekap-ph/',
        [AmountCallPhController::class, 'rekap'],
        [[RequireAppMiddleware::class, 'handleRegisteredApplication']]
    );
};
