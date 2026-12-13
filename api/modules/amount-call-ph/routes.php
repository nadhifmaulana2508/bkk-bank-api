<?php
declare(strict_types=1);

require_once __DIR__ . '/controllers/AmountCallPhController.php';
require_once __DIR__ . '/RequireVisitinMiddleware.php';

return static function (ApiRouter $router): void {
    $router->post(
        '/amount-call-ph/',
        [AmountCallPhController::class, 'index'],
        [[RequireVisitinMiddleware::class, 'handle']]
    );
};
