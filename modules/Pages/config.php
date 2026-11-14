<?php

declare(strict_types=1);

use Kaly\Core\Module;
use Kaly\Di\Definitions;
use Pages\PageRepository;
use Pages\PageResolver;
use Pages\PageUrlGenerator;
use Pages\Infrastructure\DbalPageRepository;

// The CMS owns the root: every url no other entry point claims is offered to
// its resolver. There is no convention routing: an unknown page is a 404, not
// a controller action.
return static function (Module $module, Definitions $di): void {
    $module
        ->mount('/')
        ->withoutConventionRouting()
        ->resolver(PageResolver::class, priority: 500);

    $di->bind(PageRepository::class, DbalPageRepository::class);
    $di->set(PageUrlGenerator::class, new PageUrlGenerator('/'));
};
