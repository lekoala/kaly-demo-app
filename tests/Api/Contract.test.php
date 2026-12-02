<?php

declare(strict_types=1);

use App\Tests\Support\ApiContract;
use App\Tests\Witness;
use cebe\openapi\Reader;
use Kaly\Tests\Assertion\CheckFailure;
use Nyholm\Psr7\Response;

use function Kaly\Tests\check;
use function Kaly\Tests\expect;
use function Kaly\Tests\expectResponse;
use function Kaly\Tests\test;

/**
 * @param array<string,mixed> $overrides
 * @return array<string,mixed>
 */
function apiPage(array $overrides = []): array
{
    return array_merge([
        'slug' => 'about',
        'title' => 'About this demo app',
        'body' => '<p>Body</p>',
        'updatedAt' => '2026-12-02T12:00:00+00:00',
    ], $overrides);
}

/**
 * @param array<string,mixed> $overrides
 */
function apiPageResponse(array $overrides = []): Response
{
    return new Response(
        200,
        ['Content-Type' => 'application/json'],
        json_encode(apiPage($overrides), JSON_THROW_ON_ERROR),
    );
}

/**
 * @param array<string,mixed> $overrides
 * @return array<string,mixed>
 */
function apiProblem(array $overrides = []): array
{
    return array_merge([
        'type' => 'about:blank',
        'title' => 'Unprocessable Content',
        'status' => 422,
        'errors' => [
            ['field' => null, 'code' => 'global', 'message' => 'Global failure'],
        ],
    ], $overrides);
}

/**
 * @param array<string,mixed> $body
 */
function apiJsonResponse(array $body, int $status = 200, string $type = 'application/json'): Response
{
    return new Response($status, ['Content-Type' => $type], json_encode($body, JSON_THROW_ON_ERROR));
}

return [
    test('a documented response matches the contract', function (
        Witness $witness,
        ApiContract $contract,
        string $method,
        string $path,
        array $options,
        int $status,
        string $address,
        bool $validateRequest,
    ): void {
        /** @var array{body?: string, headers?: array<string, string>, json?: mixed, form?: array<string, mixed>} $options */
        $request = $witness->client->createRequest($method, $path, $options);
        $response = $witness->client->send($request)->response();

        expectResponse($response, "{$method} {$path}")->toHaveStatus($status);
        check('the response matches the OpenAPI contract', static function () use (
            $contract,
            $address,
            $method,
            $response,
        ): void {
            $contract->assertResponse($address, $method, $response);
        });

        if ($validateRequest) {
            check('the initial request matches the OpenAPI contract', static function () use ($contract, $request): void {
                $contract->assertRequest($request);
            });
        }
    })
        ->withNamed('page', [
            'method' => 'GET',
            'path' => '/api/v1/pages/about',
            'options' => [],
            'status' => 200,
            'address' => '/api/v1/pages/{slug}',
            'validateRequest' => true,
        ])
        ->withNamed('contact accepted', [
            'method' => 'POST',
            'path' => '/api/v1/contact',
            'options' => [
                'json' => [
                    'name' => 'Ada',
                    'email' => 'ada@example.test',
                    'message' => 'I would like to know more about this demo app.',
                ],
            ],
            'status' => 202,
            'address' => '/api/v1/contact',
            'validateRequest' => true,
        ])
        ->withNamed('contact mapping error', [
            'method' => 'POST',
            'path' => '/api/v1/contact',
            'options' => [
                'json' => [
                    'email' => 'ada@example.test',
                    'message' => 'I would like to know more about this demo app.',
                ],
            ],
            'status' => 400,
            'address' => '/api/v1/contact',
            'validateRequest' => false,
        ])
        ->withNamed('contact validation error', [
            'method' => 'POST',
            'path' => '/api/v1/contact',
            'options' => [
                'json' => [
                    'name' => 'Ada',
                    'email' => 'not-an-email',
                    'message' => 'I would like to know more about this demo app.',
                ],
            ],
            'status' => 422,
            'address' => '/api/v1/contact',
            'validateRequest' => false,
        ])
        ->withNamed('contact wrong media type', [
            'method' => 'POST',
            'path' => '/api/v1/contact',
            'options' => [
                'form' => [
                    'name' => 'Ada',
                    'email' => 'ada@example.test',
                    'message' => 'I would like to know more about this demo app.',
                ],
            ],
            'status' => 415,
            'address' => '/api/v1/contact',
            'validateRequest' => false,
        ])
        ->withNamed('contact with a null phone', [
            'method' => 'POST',
            'path' => '/api/v1/contact',
            'options' => [
                'json' => [
                    'name' => 'Ada',
                    'email' => 'ada@example.test',
                    'message' => 'I would like to know more about this demo app.',
                    'phone' => null,
                ],
            ],
            'status' => 202,
            'address' => '/api/v1/contact',
            'validateRequest' => true,
        ])
        ->withNamed('contract document', [
            'method' => 'GET',
            'path' => '/api/openapi.yaml',
            'options' => [],
            'status' => 200,
            'address' => '/api/openapi.yaml',
            'validateRequest' => true,
        ])
        ->withNamed('documentation', [
            'method' => 'GET',
            'path' => '/api/docs',
            'options' => [],
            'status' => 200,
            'address' => '/api/docs',
            'validateRequest' => true,
        ]),

    test('the initial request is distinct from the transformed request', function (Witness $witness, ApiContract $contract): void {
        $initial = $witness->client->createRequest('POST', '/api/v1/contact', [
            'json' => [
                'name' => 'Ada',
                'email' => 'ada@example.test',
                'message' => 'I would like to know more about this demo app.',
            ],
        ]);

        expect($initial->getParsedBody())->toBeNull();
        check('the initial request matches the contract', static function () use ($contract, $initial): void {
            $contract->assertRequest($initial);
        });

        $witness->client->send($initial);

        $transformed = $witness->requests->last;
        expect($transformed)->notToBeNull();
        if ($transformed !== null) {
            expect($transformed)->notToBe($initial);
            expect($transformed->getMethod())->toBe('POST');
            expect($transformed->getUri()->getPath())->toBe('/api/v1/contact');
            check('the transformed request matches the contract', static function () use ($contract, $transformed): void {
                $contract->assertRequest($transformed);
            });
        }

        expect($initial->getParsedBody())->toBeNull();
    }),

    test('the served contract is the versioned file', function (Witness $witness): void {
        $response = $witness->client->get('/api/openapi.yaml')->response();

        expectResponse($response, 'contract response')
            ->toHaveStatus(200)
            ->toHaveHeader('Content-Type', 'application/yaml; charset=utf-8');

        $path = dirname(__DIR__, 2) . '/modules/Api/openapi.yaml';
        expect((string) $response->getBody())->toBe((string) file_get_contents($path));
    }),

    test('the contract parses and the docs cover every path', function (Witness $witness): void {
        $path = dirname(__DIR__, 2) . '/modules/Api/openapi.yaml';
        $spec = Reader::readFromYamlFile($path);

        expect($spec->openapi)->toBe('3.1.0');
        expect($spec->paths)->toHaveCount(4);

        $body = (string) $witness->client->get('/api/docs')->response()->getBody();
        foreach ($spec->paths as $documentedPath => $item) {
            expect($body)->toContain($documentedPath);
        }
        expect($body)->notToContain('<script');
    }),

    test('an incompatible response fails the contract check', function (ApiContract $contract): void {
        $response = new Response(200, ['Content-Type' => 'application/json'], '{"slug":1}');

        expect(static function () use ($contract, $response): void {
            $contract->assertResponse('/api/v1/pages/{slug}', 'GET', $response);
        })->toThrow(CheckFailure::class);
    }),

    test('the contract checks each page property independently', function (ApiContract $contract): void {
        check('a valid page', static function () use ($contract): void {
            $contract->assertResponse('/api/v1/pages/{slug}', 'GET', apiPageResponse());
        });

        expect(static function () use ($contract): void {
            $contract->assertResponse('/api/v1/pages/{slug}', 'GET', apiPageResponse(['slug' => 1]));
        })->toThrow(CheckFailure::class);

        expect(static function () use ($contract): void {
            $contract->assertResponse('/api/v1/pages/{slug}', 'GET', apiPageResponse(['updatedAt' => 'yesterday']));
        })->toThrow(CheckFailure::class);

        $missingTitle = apiPage();
        unset($missingTitle['title']);
        expect(static function () use ($contract, $missingTitle): void {
            $contract->assertResponse('/api/v1/pages/{slug}', 'GET', apiJsonResponse($missingTitle));
        })->toThrow(CheckFailure::class);
    }),

    test('the contract checks the nullable problem field', function (ApiContract $contract): void {
        check('field null is accepted', static function () use ($contract): void {
            $contract->assertResponse(
                '/api/v1/contact',
                'POST',
                apiJsonResponse(apiProblem(), 422, 'application/problem+json'),
            );
        });

        expect(static function () use ($contract): void {
            $problem = apiProblem([
                'errors' => [['field' => 42, 'code' => 'global', 'message' => 'Global failure']],
            ]);
            $contract->assertResponse(
                '/api/v1/contact',
                'POST',
                apiJsonResponse($problem, 422, 'application/problem+json'),
            );
        })->toThrow(CheckFailure::class);
    }),
];
