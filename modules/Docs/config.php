<?php

declare(strict_types=1);

use Kaly\Core\Module;
use Kaly\Di\Definitions;

return static function (Module $module, Definitions $di): void {
    $di->bindConvention('Docs\\Contact\\{name}Repository', 'Docs\\Contact\\Dbal{name}Repository');
};
