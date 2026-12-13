<?php

declare(strict_types=1);

use Kaly\Core\Middleware\CsrfMiddleware;
use Kaly\Core\ModuleConfig;
use Kaly\Di\Definitions;

return static function (ModuleConfig $module, Definitions $di): void {
    $module->middleware(CsrfMiddleware::class);
    $di->bindConvention('Docs\\Contact\\{name}Repository', 'Docs\\Contact\\Dbal{name}Repository');
};
