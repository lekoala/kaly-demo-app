<?php

declare(strict_types=1);

namespace App\Tests;

use Kaly\Core\App;

/**
 * A fixture application holding one broken route table per module.
 *
 * Each table compiles on first use, not at boot: a test can prove the
 * detection itself without claiming that an untouched table was validated.
 */
final readonly class BrokenTablesApp
{
    public function __construct(
        public App $app,
    ) {
    }

    public static function boot(): self
    {
        return new self(App::create(__DIR__ . '/Fixtures/broken-tables', loadEnv: false)->boot());
    }

    public function shutdown(): void
    {
        $this->app->shutdown();
    }
}
