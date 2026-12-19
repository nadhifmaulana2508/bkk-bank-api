<?php
declare(strict_types=1);

require_once __DIR__ . '/controllers/AoController.php';
require_once __DIR__ . '/controllers/EmployeeController.php';
require_once __DIR__ . '/controllers/DirectoryController.php';
require_once __DIR__ . '/controllers/HierarchyController.php';
require_once dirname(__DIR__, 2) . '/global/auth/RequireUserMiddleware.php';
require_once dirname(__DIR__, 2) . '/global/auth/RequireAppMiddleware.php';

return static function (ApiRouter $router): void {
    $router->get(
        '/api/simpeg/ao/list',
        [AoController::class, 'getAoByOffice'],
        [[RequireUserMiddleware::class, 'handle']]
    );
    $router->get('/api/simpeg/pegawai/search', [EmployeeController::class, 'search']);
    $router->get('/api/simpeg/jabatan', [DirectoryController::class, 'positions']);
    $router->get(
        '/api/simpeg/pegawai/{id_peg}/atasan',
        [HierarchyController::class, 'employeeChain']
    );
    $router->post(
        '/api/simpeg/pegawai/status',
        [EmployeeController::class, 'updateLoginStatus'],
        [[RequireAppMiddleware::class, 'handleRegisteredApplication']]
    );
    $router->get(
        '/api/simpeg/list-pegawai-aktif',
        [DirectoryController::class, 'activeEmployeeNominative'],
        [[RequireAppMiddleware::class, 'handleRegisteredApplication']]
    );
    $router->get(
        '/api/simpeg/list-pegawai-aktif/cabang',
        [DirectoryController::class, 'activeEmployeeNominativeByBranch'],
        [[RequireAppMiddleware::class, 'handleRegisteredApplication']]
    );
    $router->get(
        '/api/simpeg/unit-kerja',
        [DirectoryController::class, 'units'],
        [[RequireAppMiddleware::class, 'handleRegisteredApplication']]
    );
};
