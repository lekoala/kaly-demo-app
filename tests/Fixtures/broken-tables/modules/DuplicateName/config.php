<?php

declare(strict_types=1);

use Docs\Controller\DocsController;
use Kaly\Core\ModuleConfig;
use Kaly\Di\Definitions;
use Kaly\Router\Routes;

return static function (ModuleConfig $module, Definitions $di): void {
    $module
        ->mount('duplicate-name')
        ->routes(static function (Routes $routes): void {
            $routes->get('/', [DocsController::class, 'index'])->name('index');
            $routes->get('/failure', [DocsController::class, 'failure'])->name('index');
        });
};
