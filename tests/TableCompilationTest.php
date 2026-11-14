<?php

declare(strict_types=1);

namespace App\Tests;

use Docs\Controller\DocsController;
use Kaly\Ex;
use Kaly\Router\Routes;
use Kaly\Router\TableResolver;
use PHPUnit\Framework\TestCase;

/**
 * Declarations are checked when their table compiles, not at boot.
 *
 * The witness only compiles tables it reaches: these fixtures prove the
 * detection exists without claiming that an untouched table was validated.
 */
final class TableCompilationTest extends TestCase
{
    public function testAnInvalidMiddlewareFailsWhenTheTableCompiles(): void
    {
        $resolver = new TableResolver(static function (Routes $routes): void {
            $routes->get('/docs', [DocsController::class, 'index'])
                ->name('index')
                ->middleware(\stdClass::class);
        }, label: 'Docs route table', moduleId: 'Docs');

        $this->expectException(Ex::class);
        $this->expectExceptionMessage('stdClass');

        $resolver->collection();
    }

    public function testAMissingActionFailsWhenTheTableCompiles(): void
    {
        $resolver = new TableResolver(static function (Routes $routes): void {
            $routes->get('/docs', [DocsController::class, 'noSuchAction'])
                ->name('index');
        }, label: 'Docs route table', moduleId: 'Docs');

        $this->expectException(Ex::class);
        $this->expectExceptionMessage('noSuchAction');

        $resolver->collection();
    }

    public function testADuplicateNameFailsWhenTheTableCompiles(): void
    {
        $resolver = new TableResolver(static function (Routes $routes): void {
            $routes->get('/docs', [DocsController::class, 'index'])->name('index');
            $routes->get('/help', [DocsController::class, 'failure'])->name('index');
        }, label: 'Docs route table', moduleId: 'Docs');

        $this->expectException(Ex::class);
        $this->expectExceptionMessage('index');

        $resolver->collection();
    }
}
