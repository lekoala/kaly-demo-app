<?php

declare(strict_types=1);

namespace App\Tests;

use App\Tests\Support\SuspendingProbe;
use Fiber;
use Kaly\Core\App;
use Nyholm\Psr7\ServerRequest;

/**
 * Two request cycles active at once on one booted application.
 *
 * Fiber is only the cheapest way to force interleaving; the contract under
 * test is Kaly's concurrent isolation, not a particular runtime. The same
 * application instance then serves another request, proving the interleaved
 * cycles left nothing behind.
 */
final class ConcurrentRequestTest extends IntegrationTestCase
{
    private SuspendingProbe $probe;

    protected function configureApp(App $app): void
    {
        $this->probe = new SuspendingProbe();
        $app->middleware()->routed($this->probe);
    }

    public function testTwoInterleavedRequestsStayIsolated(): void
    {
        $app = $this->app;
        $responses = [];

        $fiberA = new Fiber(function () use ($app, &$responses): void {
            $responses['A'] = $app->handle(new ServerRequest('GET', '/docs', ['X-Probe' => 'A']));
        });
        $fiberB = new Fiber(function () use ($app, &$responses): void {
            $responses['B'] = $app->handle(new ServerRequest('GET', '/about', ['X-Probe' => 'B']));
        });

        // Both cycles reach the routed band and suspend before the controller.
        $fiberA->start();
        $fiberB->start();
        $fiberA->resume();
        $fiberB->resume();

        $this->assertTrue($fiberA->isTerminated());
        $this->assertTrue($fiberB->isTerminated());

        $this->assertSame(200, $responses['A']->getStatusCode());
        $this->assertSame(200, $responses['B']->getStatusCode());
        $this->assertStringContainsString('Documentation', (string) $responses['A']->getBody());
        $this->assertStringContainsString('About this witness', (string) $responses['B']->getBody());

        $this->assertSame($this->probe->before['A'], $this->probe->after['A']);
        $this->assertSame($this->probe->before['B'], $this->probe->after['B']);
        $this->assertNotSame($this->probe->before['A'], $this->probe->before['B']);

        // One booted application, no leaked request state.
        $this->client->get('/docs')->assertStatus(200);
        $this->client->get('/help')->assertStatus(200);
    }
}
