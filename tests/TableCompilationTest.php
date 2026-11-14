<?php

declare(strict_types=1);

namespace App\Tests;

use Kaly\Core\App;
use Kaly\Router\RouterInterface;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * Declarations are checked when their table compiles, not at boot.
 *
 * A fixture application holds one broken table per module: matching a url of
 * a module compiles that table only. The witness only compiles tables it
 * reaches: this proves the detection exists without claiming that an
 * untouched table was validated.
 */
final class TableCompilationTest extends TestCase
{
    private ?App $app = null;

    protected function tearDown(): void
    {
        $this->app?->shutdown();
    }

    /**
     * @return iterable<string,array{string,string}>
     */
    public static function brokenTables(): iterable
    {
        yield 'invalid middleware' => ['/missing-middleware', 'stdClass'];
        yield 'missing action' => ['/missing-action', 'noSuchAction'];
        yield 'duplicate name' => ['/duplicate-name', "'index'"];
    }

    #[DataProvider('brokenTables')]
    public function testAnInvalidDeclarationFailsWhenItsTableCompiles(string $path, string $cause): void
    {
        $this->app = App::create(__DIR__ . '/Fixtures/broken-tables', loadEnv: false)->boot();
        $router = $this->app->container()->get(RouterInterface::class);

        try {
            $router->match(new ServerRequest('GET', $path));
        } catch (Throwable $e) {
            $this->assertStringContainsString($cause, $e->getMessage());
            return;
        }
        $this->fail("The broken table behind '{$path}' compiled");
    }

    public function testBootDoesNotCompileTables(): void
    {
        $this->app = App::create(__DIR__ . '/Fixtures/broken-tables', loadEnv: false)->boot();

        $this->assertTrue($this->app->isBooted());
    }
}
