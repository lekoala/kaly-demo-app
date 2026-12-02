<?php

declare(strict_types=1);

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
];
