<?php

declare(strict_types=1);

use App\Tests\Buggregator\BuggregatorProbe;
use Kaly\Util\Assert;
use Kaly\Util\Json;

use function Kaly\Tests\expect;
use function Kaly\Tests\expectResponse;
use function Kaly\Tests\test;

return [
    test('the contact scenario reaches every Buggregator channel', function (BuggregatorProbe $probe): void {
        $email = 'e2e+' . $probe->runId . '@example.test';

        $response = $probe->client->request('POST', '/docs/contact', [
            'form' => [
                'name' => 'Ada',
                'email' => $email,
                'phone' => '+32 470 12 34 56',
                'message' => 'A full observability scenario for the witness.',
            ],
        ])->response();

        expectResponse($response, 'Buggregator contact submission')->toHaveStatus(303);
        expect($probe->runWorker())->toBe(1);

        $correlationId = $probe->lastContactId();
        $events = $probe->waitForEvents(static function (array $events) use ($correlationId): bool {
            $types = [];
            foreach ($events as $event) {
                $types[] = Assert::string($event['type'] ?? null, 'A Buggregator event has no string type');
            }
            $serialized = Json::encode($events, JSON_UNESCAPED_SLASHES);

            return (
                str_contains($serialized, $correlationId)
                && in_array('smtp', $types, true)
                && in_array('sms', $types, true)
                && in_array('monolog', $types, true)
                && in_array('http-dump', $types, true)
                && in_array('profiler', $types, true)
            );
        });

        $serialized = Json::encode($events, JSON_UNESCAPED_SLASHES);
        expect($serialized)->toContain($email);
        expect($serialized)->toContain('"type":"smtp"');
        expect($serialized)->toContain('"type":"sms"');
        expect($serialized)->toContain('"type":"monolog"');
        expect($serialized)->toContain('"type":"http-dump"');
        expect($serialized)->toContain('"type":"profiler"');
        expect($serialized)->toContain('"gateway":"twilio"');

        $traces = $probe->waitFor(
            '/api/sentry/traces?window=all&limit=50&project=' . rawurlencode($probe->project),
            static fn(array $payload): bool => str_contains(
                Json::encode($payload, JSON_UNESCAPED_SLASHES),
                'POST /docs/contact',
            ),
        );
        $serializedTraces = Json::encode($traces, JSON_UNESCAPED_SLASHES);
        expect($serializedTraces)->toContain('POST /docs/contact');
        expect($serializedTraces)->toContain('mail.send');
        expect($serializedTraces)->toContain('sms.send');
        expect($serializedTraces)->toContain('http.crm');
    }),

    test('an HTTP failure is captured once by Sentry', function (BuggregatorProbe $probe): void {
        $response = $probe->client->request('GET', '/docs/failure')->response();
        expectResponse($response, 'failure response')->toHaveStatus(500);

        $exceptions = $probe->waitForExceptions(static fn(array $exceptions): bool => $exceptions !== []);

        $matching = 0;
        foreach ($exceptions as $exception) {
            $eventId = Assert::string($exception['event_id'] ?? null, 'A Sentry exception has no event_id');
            if (($probe->exceptionTags($eventId)['e2e_run_id'] ?? null) === $probe->runId) {
                $matching++;
            }
        }

        expect($matching)->toBe(1);
    }),
];
