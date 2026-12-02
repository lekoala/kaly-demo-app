<?php

declare(strict_types=1);

use App\Tests\Buggregator\BuggregatorProbe;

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
            $types = array_map(static fn(array $event): mixed => $event['type'] ?? null, $events);
            $serialized = json_encode($events);

            return (
                str_contains((string) $serialized, $correlationId)
                && in_array('smtp', $types, true)
                && in_array('sms', $types, true)
                && in_array('monolog', $types, true)
                && in_array('http-dump', $types, true)
                && in_array('profiler', $types, true)
            );
        });

        $serialized = (string) json_encode($events, JSON_UNESCAPED_SLASHES);
        expect($serialized)->toContain($email);
        expect($serialized)->toContain('"type":"smtp"');
        expect($serialized)->toContain('"type":"sms"');
        expect($serialized)->toContain('"type":"monolog"');
        expect($serialized)->toContain('"type":"http-dump"');
        expect($serialized)->toContain('"type":"profiler"');
        expect($serialized)->toContain('"gateway":"twilio"');

        $traces = $probe->waitFor('/api/sentry/traces?window=all&project=kaly-witness&limit=50', static fn(
            array $payload,
        ): bool => str_contains((string) json_encode($payload, JSON_UNESCAPED_SLASHES), 'POST /docs/contact'));
        $serializedTraces = (string) json_encode($traces, JSON_UNESCAPED_SLASHES);
        expect($serializedTraces)->toContain('POST /docs/contact');
        expect($serializedTraces)->toContain('mail.send');
        expect($serializedTraces)->toContain('sms.send');
        expect($serializedTraces)->toContain('http.crm');
    }),

    test('an HTTP failure is captured once by Sentry', function (BuggregatorProbe $probe): void {
        $response = $probe->client->request('GET', '/docs/failure')->response();
        expectResponse($response, 'failure response')->toHaveStatus(500);

        $payload = $probe->waitFor(
            '/api/sentry/exceptions?window=all&project=kaly-witness&limit=50&grouped=false',
            static fn(array $data): bool => ($data['data'] ?? []) !== [],
        );

        $data = $payload['data'] ?? null;
        if (!is_array($data)) {
            throw new RuntimeException('The Sentry exceptions payload has no data list.');
        }

        $matching = 0;
        foreach ($data as $item) {
            if (!is_array($item) || !is_string($item['event_id'] ?? null)) {
                continue;
            }
            $detail = $probe->get('/api/sentry/exceptions/' . $item['event_id']);
            $tags = $detail['payload']['tags'] ?? null;
            if (is_array($tags) && ($tags['e2e_run_id'] ?? null) === $probe->runId) {
                $matching++;
            }
        }

        expect($matching)->toBe(1);
    }),
];
