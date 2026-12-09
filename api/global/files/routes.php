<?php
declare(strict_types=1);

require_once __DIR__ . '/FileController.php';
require_once dirname(__DIR__) . '/auth/RequireAppMiddleware.php';

return static function (ApiRouter $router): void {
    $applicationMiddleware = [[RequireAppMiddleware::class, 'handleRegisteredApplication']];

    $router->post('/api/v1/files', [FileController::class, 'upload'], $applicationMiddleware);
    $router->get('/api/v1/files/{id}', [FileController::class, 'show'], $applicationMiddleware);
    $router->get('/api/v1/files/{id}/content', [FileController::class, 'content'], $applicationMiddleware);
};
