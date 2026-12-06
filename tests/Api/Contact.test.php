<?php

declare(strict_types=1);

use App\Tests\Support\ApiJson;
use App\Tests\Witness;

use function Kaly\Tests\expect;
use function Kaly\Tests\expectResponse;
use function Kaly\Tests\test;

/**
 * The one valid payload shared by the scenarios.
 *
 * @return array<string,string>
 */
function apiContactPayload(): array
{
    return [
        'name' => 'Ada',
        'email' => 'ada@example.test',
        'message' => 'I would like to know more about this demo app.',
    ];
}

return [
    test('a valid json submission is accepted and queued', function (Witness $witness): void {
        $response = $witness->client->request('POST', '/api/v1/contact', [
            'json' => apiContactPayload(),
        ])->response();

        expectResponse($response, 'contact response')
            ->toHaveStatus(202)
            ->toHaveHeader('Content-Type', 'application/json')
            ->toHaveJsonSubset(['status' => 'accepted']);

        $body = ApiJson::body($response);
        expect($body['id'])->toBeString();
        expect($body['id'])->notToBe('');
        expect($body['status'])->toBe('accepted');

        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM contact_messages'))->toBe(1);
        expect($witness->connection->fetchOne('SELECT email FROM contact_messages'))->toBe('ada@example.test');
        expect($witness->connection->fetchOne('SELECT status FROM kaly_tasks'))->toBe('pending');
        expect($witness->mailer->count())->toBe(0);
    }),

    test('the worker delivers the api acknowledgement', function (Witness $witness): void {
        $witness->client->request('POST', '/api/v1/contact', [
            'json' => apiContactPayload(),
        ])->response();

        expect($witness->runWorker())->toBe(1);
        expect($witness->mailer->count())->toBe(1);
        expect($witness->connection->fetchOne('SELECT status FROM kaly_tasks'))->toBe('done');
    }),

    test('a missing field is a mapping error', function (Witness $witness): void {
        $payload = apiContactPayload();
        unset($payload['name']);

        $response = $witness->client->request('POST', '/api/v1/contact', ['json' => $payload])->response();

        expectResponse($response, 'mapping response')
            ->toHaveStatus(400)
            ->toHaveHeader('Content-Type', 'application/problem+json');

        $problem = ApiJson::body($response);
        expect($problem['status'])->toBe(400);
        $errors = ApiJson::errorCodes($problem);
        expect($errors)->toHaveKey('name');
        expect($errors['name'])->toBe('required');
    }),

    test('an invalid email is a validation error', function (Witness $witness): void {
        $payload = apiContactPayload();
        $payload['email'] = 'not-an-email';

        $response = $witness->client->request('POST', '/api/v1/contact', ['json' => $payload])->response();

        expectResponse($response, 'validation response')
            ->toHaveStatus(422)
            ->toHaveHeader('Content-Type', 'application/problem+json');

        $problem = ApiJson::body($response);
        expect($problem['status'])->toBe(422);
        $errors = ApiJson::errorCodes($problem);
        expect($errors)->toHaveKey('email');
        expect($errors['email'])->toBe('email');
        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM contact_messages'))->toBe(0);
    }),

    test('an empty json phone is a validation error', function (Witness $witness): void {
        $payload = apiContactPayload();
        $payload['phone'] = '';

        $response = $witness->client->request('POST', '/api/v1/contact', ['json' => $payload])->response();

        expectResponse($response, 'empty phone response')
            ->toHaveStatus(422)
            ->toHaveHeader('Content-Type', 'application/problem+json');

        $problem = ApiJson::body($response);
        expect($problem['status'])->toBe(422);
        $errors = ApiJson::errorCodes($problem);
        expect($errors)->toHaveKey('phone');
        expect($errors['phone'])->toBe('pattern');
        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM contact_messages'))->toBe(0);
        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM kaly_tasks'))->toBe(0);
    }),

    test('a short message is a validation error', function (Witness $witness): void {
        $payload = apiContactPayload();
        $payload['message'] = 'short';

        $response = $witness->client->request('POST', '/api/v1/contact', ['json' => $payload])->response();

        expectResponse($response, 'short message response')
            ->toHaveStatus(422)
            ->toHaveHeader('Content-Type', 'application/problem+json');

        $problem = ApiJson::body($response);
        $errors = ApiJson::errorCodes($problem);
        expect($errors)->toHaveKey('message');
    }),

    test('malformed json is a bad request', function (Witness $witness): void {
        $response = $witness->client->request('POST', '/api/v1/contact', [
            'body' => '{"name":',
            'headers' => ['Content-Type' => 'application/json'],
        ])->response();

        expectResponse($response, 'malformed json response')
            ->toHaveStatus(400)
            ->toHaveHeader('Content-Type', 'application/problem+json');

        $problem = ApiJson::body($response);
        expect($problem['detail'])->toBe('The request body is not valid JSON');
    }),

    test('an empty body is a bad request', function (Witness $witness): void {
        $response = $witness->client->request('POST', '/api/v1/contact', [
            'body' => '',
            'headers' => ['Content-Type' => 'application/json'],
        ])->response();

        expectResponse($response, 'empty body response')
            ->toHaveStatus(400)
            ->toHaveHeader('Content-Type', 'application/problem+json');
    }),

    test('an array body is refused by the object policy', function (Witness $witness): void {
        $response = $witness->client->request('POST', '/api/v1/contact', [
            'json' => [apiContactPayload()],
        ])->response();

        expectResponse($response, 'array body response')
            ->toHaveStatus(400)
            ->toHaveHeader('Content-Type', 'application/problem+json');

        $problem = ApiJson::body($response);
        expect($problem['detail'])->toBe('The JSON request body must be an object');
    }),

    test('a scalar body is refused', function (Witness $witness): void {
        $response = $witness->client->request('POST', '/api/v1/contact', [
            'body' => '"hello"',
            'headers' => ['Content-Type' => 'application/json'],
        ])->response();

        expectResponse($response, 'scalar body response')
            ->toHaveStatus(400)
            ->toHaveHeader('Content-Type', 'application/problem+json');
    }),

    test('a form body is refused with 415', function (Witness $witness): void {
        $response = $witness->client->request('POST', '/api/v1/contact', [
            'form' => apiContactPayload(),
        ])->response();

        expectResponse($response, 'form body response')
            ->toHaveStatus(415)
            ->toHaveHeader('Content-Type', 'application/problem+json')
            ->toHaveJsonSubset(['status' => 415]);
    }),

    test('the query string is not a second input', function (Witness $witness): void {
        $response = $witness->client->request('POST', '/api/v1/contact', [
            'json' => apiContactPayload(),
            'query' => ['name' => 'From the URL'],
        ])->response();

        expectResponse($response, 'query response')
            ->toHaveStatus(400)
            ->toHaveHeader('Content-Type', 'application/problem+json');

        $problem = ApiJson::body($response);
        expect($problem['detail'])->toContain('query string');
    }),

    test('a numeric name follows the documented input mapping', function (Witness $witness): void {
        $payload = apiContactPayload();
        $payload['name'] = 123;

        $response = $witness->client->request('POST', '/api/v1/contact', ['json' => $payload])->response();

        expectResponse($response, 'numeric name response')
            ->toHaveStatus(202)
            ->toHaveHeader('Content-Type', 'application/json');
        expect($witness->connection->fetchOne('SELECT name FROM contact_messages'))->toBe('123');
    }),
];
