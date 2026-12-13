<?php

declare(strict_types=1);

use Api\OpenApiController;
use Api\V1\ContactController;
use Api\V1\PageController;
use Kaly\Core\ModuleConfig;
use Kaly\Router\Routes;

return static function (ModuleConfig $module): void {
    $module->routes(static function (Routes $routes): void {
        // Versioning is a group, not a module: v2 will expose other
        // representations of the same application, with its own policy.
        $routes->group('/v1', static function (Routes $routes): void {
            $routes->get('/pages/{slug}', [PageController::class, 'show'])->name('v1.page')->where(
                'slug',
                '[a-z0-9-]+',
            );

            $routes->post('/contact', [ContactController::class, 'submit'])->name('v1.contact');
        });

        $routes->get('/openapi.yaml', [OpenApiController::class, 'spec'])->name('openapi');
        $routes->get('/docs', [OpenApiController::class, 'docs'])->name('docs');
    });
};
