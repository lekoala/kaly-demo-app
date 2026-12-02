<?php

declare(strict_types=1);

use App\Tests\Witness;
use Nyholm\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;

use function Kaly\Tests\expect;
use function Kaly\Tests\test;

return [
    test('two interleaved requests stay isolated', function (Witness $witness): void {
        $app = $witness->app;
        $responseA = null;
        $responseB = null;

        $fiberA = new Fiber(function () use ($app, &$responseA): void {
            $responseA = $app->handle(new ServerRequest('GET', '/docs', ['X-Probe' => 'A']));
        });
        $fiberB = new Fiber(function () use ($app, &$responseB): void {
            $responseB = $app->handle(new ServerRequest('GET', '/about', ['X-Probe' => 'B']));
        });

        // Both cycles reach the routed band and suspend before the controller.
        $fiberA->start();
        $fiberB->start();
        $fiberA->resume();
        $fiberB->resume();

        expect($fiberA->isTerminated())->toBeTrue();
        expect($fiberB->isTerminated())->toBeTrue();

        if (!$responseA instanceof ResponseInterface || !$responseB instanceof ResponseInterface) {
            throw new RuntimeException('Both fibers should have produced a response');
        }

        expect($responseA->getStatusCode())->toBe(200);
        expect($responseB->getStatusCode())->toBe(200);
        expect((string) $responseA->getBody())->toContain('Documentation');
        expect((string) $responseB->getBody())->toContain('About this demo app');

        expect($witness->probe->before)->toHaveKey('A');
        expect($witness->probe->before)->toHaveKey('B');
        expect($witness->probe->after)->toHaveKey('A');
        expect($witness->probe->after)->toHaveKey('B');

        $beforeA = $witness->probe->before['A'] ?? 0;
        $afterA = $witness->probe->after['A'] ?? 0;
        $beforeB = $witness->probe->before['B'] ?? 0;

        expect($beforeA)->toBe($afterA);
        expect($beforeB)->toBe($witness->probe->after['B'] ?? 0);
        expect($beforeA)->notToBe($beforeB);
        expect($beforeA)->notToBe(0);

        // One booted application, no leaked request state.
        expect($witness->client->request('GET', '/docs')->response()->getStatusCode())->toBe(200);
        expect($witness->client->request('GET', '/help')->response()->getStatusCode())->toBe(200);
    }),
];
