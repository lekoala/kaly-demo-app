<?php

declare(strict_types=1);

use App\Tests\Witness;

use function Kaly\Tests\expect;
use function Kaly\Tests\expectResponse;
use function Kaly\Tests\test;

return [
    test('declared routes and the claim', function (Witness $witness): void {
        expect($witness->body('/docs'))->toContain('Documentation');
        expect($witness->body('/docs'))->toContain('href="/docs/guides/deploying"');

        $guide = $witness->body('/docs/guides/getting-started');
        expect($guide)->toContain('Getting started');
        expect($guide)->toContain('docs:guide');

        $help = $witness->body('/help');
        expect($help)->toContain('This page is a <strong>claim</strong>');

        // A claim is an island: the mounted table does not answer there.
        expect($witness->client->request('GET', '/docs/help')->response()->getStatusCode())->toBe(404);
    }),

    test('canonical redirects keep the post method', function (Witness $witness): void {
        // App::default() removes trailing slashes. A canonical redirect is a
        // 307, so replaying it must submit the form again, not fetch it.
        $response = $witness->client->request('POST', '/docs/contact/', [
            'form' => [
                '_csrf' => $witness->csrfToken(),
                'name' => 'Ada',
                'email' => 'ada@example.test',
                'message' => 'Hello from a non canonical url.',
            ],
            'maxRedirects' => 2,
        ])->response();

        expectResponse($response, 'replayed canonical redirect')
            ->toHaveStatus(200)
            ->toHaveBodyContaining('Message sent');
        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM contact_messages'))->toBe(1);
    }),

    test('method not allowed is authoritative', function (Witness $witness): void {
        $response = $witness->client->request('POST', '/docs/guides/getting-started')->response();
        expect($response->getStatusCode())->toBe(405);
        expect($response->getHeaderLine('Allow'))->toContain('GET');
    }),

    test('unknown content is not found', function (Witness $witness): void {
        expect($witness->client->request('GET', '/no-such-page')->response()->getStatusCode())->toBe(404);
        expect($witness->client->request('GET', '/docs/guides/no-such-guide')->response()->getStatusCode())->toBe(404);

        // A failure does not poison the next request on the same booted app.
        expect($witness->client->request('GET', '/docs/failure')->response()->getStatusCode())->toBe(500);
        expect($witness->client->request('GET', '/docs')->response()->getStatusCode())->toBe(200);
    }),

    test('many sequential requests on one booted application', function (Witness $witness): void {
        for ($i = 0; $i < 6; $i++) {
            expect($witness->client->request('GET', '/')->response()->getStatusCode())->toBe(200);
            expect($witness->client->request('GET', '/docs')->response()->getStatusCode())->toBe(200);
            expect($witness->client->request('GET', '/help')->response()->getStatusCode())->toBe(200);
            expect($witness->client->request('GET', '/about')->response()->getStatusCode())->toBe(200);
        }

        // The container was built once, and the last request still sees a
        // clean context after all of them.
        expect($witness->body('/docs'))->toContain('Documentation');
    }),
];
