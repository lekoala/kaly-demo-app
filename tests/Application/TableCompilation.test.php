<?php

declare(strict_types=1);

use App\Tests\BrokenTablesApp;
use Kaly\Router\RouterInterface;
use Nyholm\Psr7\ServerRequest;

use function Kaly\Tests\expect;
use function Kaly\Tests\test;

return [
    test('an invalid declaration fails when its table compiles', function (
        BrokenTablesApp $fixture,
        string $path,
        string $cause,
    ): void {
        $router = $fixture->app->container()->get(RouterInterface::class);

        try {
            $router->match(new ServerRequest('GET', $path));
        } catch (Throwable $e) {
            expect($e->getMessage())->toContain($cause);

            return;
        }

        throw new RuntimeException("The broken table behind '{$path}' compiled");
    })
        ->withNamed('invalid middleware', ['path' => '/missing-middleware', 'cause' => 'stdClass'])
        ->withNamed('missing action', ['path' => '/missing-action', 'cause' => 'noSuchAction'])
        ->withNamed('duplicate name', ['path' => '/duplicate-name', 'cause' => "'index'"]),

    test('boot does not compile tables', function (BrokenTablesApp $fixture): void {
        expect($fixture->app->isBooted())->toBeTrue();
    }),
];
