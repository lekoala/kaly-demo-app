<?php

declare(strict_types=1);

use Docs\Controller\ContactController;
use Docs\Controller\DocsController;
use Docs\Controller\HelpController;
use Kaly\Core\Module;
use Kaly\Router\Routes;

// All the routing of this module. Kaly never discovers routes.php:
// config.php requires this file explicitly. The claim owns /help outside the
// /docs segment, with its own table.
return static function (Module $module): void {
    $module->mount('docs');

    $module->routes(static function (Routes $routes): void {
        $routes->get('/', [DocsController::class, 'index'])->name('index');
        $routes->get('/guides/{slug}', [DocsController::class, 'guide'])
            ->name('guide')
            ->where('slug', '[a-z0-9-]+');

        $routes->get('/contact', [ContactController::class, 'form'])->name('contact');
        $routes->post('/contact', [ContactController::class, 'submitAction'])->name('contact.submit');
        $routes->get('/contact/sent', [ContactController::class, 'sent'])->name('contact.sent');

        $routes->get('/failure', [DocsController::class, 'failure'])->name('failure');
    });

    $module->claim('/help', static function (Routes $routes): void {
        $routes->get('/', [HelpController::class, 'index'])->name('help');
    });
};
