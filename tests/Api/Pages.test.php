<?php

declare(strict_types=1);

use App\Tests\Support\ApiJson;
use App\Tests\Witness;

use function Kaly\Tests\expect;
use function Kaly\Tests\expectResponse;
use function Kaly\Tests\test;

return [
    test('a published page is exposed as json', function (Witness $witness): void {
        $response = $witness->client->get('/api/v1/pages/about')->response();

        expectResponse($response, 'page response')->toHaveStatus(200)->toHaveHeader('Content-Type', 'application/json');

        $page = ApiJson::body($response);
        expect($page)->toBeArray();
        expect($page['slug'])->toBe('about');
        expect($page['title'])->toBe('About this demo app');
        expect($page['body'])->toContain('Two modules share one application');
        expect($page['updatedAt'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/');
    }),

    test('an unknown page is a problem without an accept header', function (Witness $witness): void {
        $response = $witness->client->get('/api/v1/pages/does-not-exist')->response();

        expectResponse($response, 'missing page response')
            ->toHaveStatus(404)
            ->toHaveHeader('Content-Type', 'application/problem+json')
            ->toHaveJsonSubset([
                'status' => 404,
                'title' => 'Not Found',
            ]);

        $problem = ApiJson::body($response);
        expect($problem['status'])->toBe(404);
        expect($problem['title'])->toBe('Not Found');
        expect($problem)->notToHaveKey('detail');
    }),

    test('a read route answers 405 before any body policy', function (Witness $witness): void {
        $response = $witness->client->request('POST', '/api/v1/pages/about', [
            'form' => ['name' => 'Not JSON'],
        ])->response();

        expectResponse($response, 'method response')
            ->toHaveStatus(405)
            ->toHaveHeader('Allow', 'GET, HEAD')
            ->toHaveHeader('Content-Type', 'application/problem+json');
    }),

    test('an unknown api url answers 404 before any body policy', function (Witness $witness): void {
        $response = $witness->client->request('POST', '/api/v1/nope', [
            'form' => ['name' => 'Not JSON'],
        ])->response();

        expectResponse($response, 'unknown api response')
            ->toHaveStatus(404)
            ->toHaveHeader('Content-Type', 'application/problem+json');
    }),

    test('a nested cms path is not a v1 slug', function (Witness $witness): void {
        $response = $witness->client->get('/api/v1/pages/field-notes/hello')->response();

        expectResponse($response, 'nested path response')
            ->toHaveStatus(404)
            ->toHaveHeader('Content-Type', 'application/problem+json');
    }),

    test('an unversioned api path is not exposed', function (Witness $witness): void {
        $response = $witness->client->get('/api/v2/pages/about')->response();

        expectResponse($response, 'v2 response')
            ->toHaveStatus(404)
            ->toHaveHeader('Content-Type', 'application/problem+json');
    }),
];
