<?php

declare(strict_types=1);

use Docs\Controller\DocsController;
use Kaly\Core\Module;
use Kaly\Di\Definitions;
use Kaly\Router\Routes;

return static function (Module $module, Definitions $di): void {
    $module->mount('missing-action')->routes(static function (Routes $routes): void {
        $routes->get('/', [DocsController::class, 'noSuchAction'])->name('index');
    });
};
