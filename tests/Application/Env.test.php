<?php

declare(strict_types=1);

use Kaly\Core\App;
use Kaly\Util\Env;

use function Kaly\Tests\expect;
use function Kaly\Tests\test;

return [
    test('the versioned .env accepts commented-out assignments', function (): void {
        $env = Env::parse(dirname(__DIR__, 2) . '/.env');

        expect($env)->toHaveKey('APP_DEBUG');
        expect(array_key_exists('# SENTRY_DSN', $env))->toBeFalse();
        expect(array_key_exists('SENTRY_DSN', $env))->toBeFalse();
    }),

    test('insecure HTTP is rejected outside development', function (): void {
        $_ENV['HTTP_CLIENT_INSECURE'] = 'true';

        try {
            /** @var App $app */
            $app = require dirname(__DIR__, 2) . '/bootstrap.php';

            expect(static fn() => $app->boot())->toThrow(LogicException::class, 'HTTP_CLIENT_INSECURE');
        } finally {
            unset($_ENV['HTTP_CLIENT_INSECURE']);
        }
    }),
];
