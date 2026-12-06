<?php

declare(strict_types=1);

use App\Infrastructure\Observability\LoggerFactory;
use App\Infrastructure\Observability\NoopProfiler;
use App\Infrastructure\Observability\NoopTracer;
use App\Infrastructure\Observability\ProfilerFactory;
use App\Notifications\CrmConfig;
use App\Notifications\CrmResult;
use App\Notifications\HttpCrmNotifier;
use App\Notifications\HttpSmsSender;
use App\Notifications\SmsConfig;
use App\Tests\Support\FakeNetworkException;
use App\Tests\Support\RecordingHttpClient;
use App\Tests\Support\RecordingTracer;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Log\NullLogger;

use function Kaly\Tests\expect;
use function Kaly\Tests\test;

$factory = new Psr17Factory();

return [
    test('the SMS adapter sends a Twilio payload', function () use ($factory): void {
        $http = new RecordingHttpClient([$factory->createResponse(200)]);
        $tracer = new RecordingTracer();
        $tracer->traceparent = 'trace-parent';
        $sender = new HttpSmsSender(
            $http,
            $factory,
            $factory,
            new SmsConfig('http://buggregator.test/sms/twilio', '+10000000000'),
            $tracer,
            new NullLogger(),
        );

        $sender->send('+32 470 12 34 56', 'Hello Ada', 'correlation-1');

        expect(count($http->requests))->toBe(1);
        $request = $http->requests[0];
        expect($request->getMethod())->toBe('POST');
        expect((string) $request->getUri())->toBe('http://buggregator.test/sms/twilio');
        expect($request->getHeaderLine('sentry-trace'))->toBe('trace-parent');

        /** @var array<string, string> $payload */
        $payload = json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR);
        expect($payload['MessageSid'])->toBe('SMcorrelation-1');
        expect($payload['From'])->toBe('+10000000000');
        expect($payload['To'])->toBe('+32 470 12 34 56');
        expect($payload['Body'])->toBe('Hello Ada');
        expect($tracer->spans[0]['name'])->toBe('sms.send');
    }),

    test('the CRM adapter maps status classes and boundaries to a delivery policy', function (int $status, CrmResult $expected) use ($factory): void {
        $tracer = new RecordingTracer();
        $config = new CrmConfig('http://buggregator.test/mock/crm/events', 'kaly-demo-app');
        $http = new RecordingHttpClient([$factory->createResponse($status)]);
        $crm = new HttpCrmNotifier($http, $factory, $factory, $config, $tracer, new NullLogger());

        expect($crm->notify('one', 'ada@example.test', null))->toBe($expected);
        expect(count($http->requests))->toBe(1);
        expect($http->requests[0]->getHeaderLine('X-Buggregator-Project'))->toBe('kaly-demo-app');
        expect($http->requests[0]->getHeaderLine('Idempotency-Key'))->toBe('one');
    })
        ->withDataset([
            '200 is the lower success boundary' => [200, CrmResult::Accepted],
            '202 is accepted' => [202, CrmResult::Accepted],
            '299 is the upper success boundary' => [299, CrmResult::Accepted],
            '300 leaves the success class' => [300, CrmResult::Rejected],
            '400 is a business rejection' => [400, CrmResult::Rejected],
            '408 is a retryable timeout' => [408, CrmResult::Retryable],
            '425 is retryable when sent too early' => [425, CrmResult::Retryable],
            '429 is a retryable rate limit' => [429, CrmResult::Retryable],
            '499 remains a business rejection' => [499, CrmResult::Rejected],
            '500 is the lower retryable server boundary' => [500, CrmResult::Retryable],
            '503 is retryable' => [503, CrmResult::Retryable],
        ]),

    test('a CRM transport failure is retryable', function () use ($factory): void {
        $request = $factory->createRequest('POST', 'http://buggregator.test/mock/crm/events');
        $http = new RecordingHttpClient([], new FakeNetworkException($request));
        $crm = new HttpCrmNotifier(
            $http,
            $factory,
            $factory,
            new CrmConfig('http://buggregator.test/mock/crm/events'),
            new NoopTracer(),
            new NullLogger(),
        );

        expect($crm->notify('one', 'ada@example.test', null))->toBe(CrmResult::Retryable);
    }),

    test('a failing log socket never breaks the caller', function (): void {
        // Nothing listens on this port: WhatFailureGroupHandler swallows it.
        $logger = LoggerFactory::create('tcp://127.0.0.1:1', new NoopTracer());

        $logger->info('still alive');

        expect(true)->toBeTrue();
    }),

    test('an empty profiler endpoint is a no-op', function (): void {
        expect(ProfilerFactory::create('', 1.0, 'wall'))->toBeInstanceOf(NoopProfiler::class);
    }),
];
