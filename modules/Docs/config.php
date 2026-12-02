<?php

declare(strict_types=1);

use Kaly\Core\Module;
use Kaly\Di\Definitions;

return static function (Module $module, Definitions $di): void {
    /** @var Closure(Module): void $routes */
    $routes = require __DIR__ . '/routes.php';
    $routes($module);

    $di->bindConvention('Docs\\Contact\\{name}Repository', 'Docs\\Contact\\Dbal{name}Repository');
};
