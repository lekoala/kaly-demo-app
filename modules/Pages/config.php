<?php

declare(strict_types=1);

use Kaly\Core\ModuleConfig;
use Kaly\Di\Definitions;
use Pages\PageResolver;
use Pages\PageUrlGenerator;

// The CMS owns the root: every url no other entry point claims is offered to
// its resolver. There is no convention routing: an unknown page is a 404, not
// a controller action.
return static function (ModuleConfig $module, Definitions $di): void {
    $module->mount('/')->withoutConventionRouting()->resolver(PageResolver::class, priority: 500);

    $di->bindConvention('Pages\\{name}Repository', 'Pages\\Infrastructure\\Dbal{name}Repository');
    $di->instance(PageUrlGenerator::class, new PageUrlGenerator('/'));
};
