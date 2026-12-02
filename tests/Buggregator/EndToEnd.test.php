<?php

declare(strict_types=1);

use App\Tests\Buggregator\BuggregatorProbe;
use Kaly\Util\Assert;
use Kaly\Util\Json;
use Kaly\Util\Types;

use function Kaly\Tests\expect;
use function Kaly\Tests\expectResponse;
use function Kaly\Tests\test;

return [
    test('two contact runs are correlated individually', function (BuggregatorProbe $probe): void {
        /**
         * @return array{id: string, email: string}
         */
        $submit = static function (string $suffix) use ($probe): array {
            $email = 'e2e+' . $probe->runId . '+' . $suffix . '@example.test';

            $response = $probe->client->request('POST', '/docs/contact', [
                'form' => [
                    '_csrf' => $probe->csrfToken(),
                    'name' => 'Ada',
                    'email' => $email,
                    'phone' => '+32 470 12 34 56',
                    'message' => 'A full observability scenario for the demo app.',
                ],
            ])->response();

            expectResponse($response, 'Buggregator contact submission')->toHaveStatus(303);
            expect($probe->runWorker())->toBe(1);

            return ['id' => $probe->lastContactId(), 'email' => $email];
        };

        /**
         * @param array<string, list<array<string, mixed>>> $events
         */
        $assertEvents = static function (
            array $events,
            string $correlationId,
            string $email,
            string $otherCorrelationId,
            string $otherEmail,
            string $project,
        ): void {
            expect($events['smtp'])->toHaveCount(1);
            expect($events['sms'])->toHaveCount(1);
            expect($events['http-dump'])->toHaveCount(1);
            expect($events['monolog'])->toHaveCount(3);

            foreach ($events as $type => $typeEvents) {
                $serialized = Json::encode($typeEvents, JSON_UNESCAPED_SLASHES);
                expect($serialized)->toContain($correlationId);
                expect($serialized)->notToContain($otherCorrelationId);
                expect($serialized)->notToContain($otherEmail);
                expect($serialized)->toContain($project);

                foreach ($typeEvents as $event) {
                    expect(Assert::string($event['project'] ?? null, "The {$type} event has no project"))
                        ->toBe($project);
                }
            }

            expect(Json::encode($events['smtp'], JSON_UNESCAPED_SLASHES))->toContain($email);
            expect(Json::encode($events['http-dump'], JSON_UNESCAPED_SLASHES))->toContain($email);
            expect(Json::encode($events['sms'], JSON_UNESCAPED_SLASHES))->toContain('"gateway":"twilio"');
        };

        /**
         * @param array<string, mixed> $trace
         */
        $assertTrace = static function (BuggregatorProbe $probe, array $trace, string $correlationId): void {
            $transaction = Assert::isMap($trace['transaction'] ?? null, 'The trace has no transaction object');
            expect(Assert::string($transaction['transaction_name'] ?? null, 'The transaction has no name'))
                ->toBe('POST /docs/contact');

            $ops = [];
            foreach ($probe->spans($trace) as $span) {
                $attributes = Assert::isMap($span['attributes'] ?? [], 'A Sentry span has no attributes object');
                expect(Types::stringOrNull($attributes['correlation_id'] ?? null))->toBe($correlationId);
                $ops[] = Assert::string($span['op'] ?? null, 'A Sentry span has no op');
            }

            expect($ops)->toContain('http.crm');
            expect($ops)->toContain('mail.send');
            expect($ops)->toContain('sms.send');
        };

        /**
         * @param array<string, mixed> $profile
         */
        $assertProfile = static function (BuggregatorProbe $probe, array $profile, string $traceId): void {
            $payload = Assert::isMap($profile['payload'] ?? null, 'The profiler event has no payload');
            $tags = Assert::isMap($payload['tags'] ?? null, 'The profiler event has no tags');
            expect(Assert::string($tags['name'] ?? null, 'The profiler event has no name'))->toBe('POST /docs/contact');
            expect(Assert::string($tags['trace_id'] ?? null, 'The profiler event has no trace id'))->toBe($traceId);
            expect(Assert::string($profile['project'] ?? null, 'The profiler event has no project'))
                ->toBe($probe->project);
        };

        $first = $submit('first');
        $firstEvents = $probe->waitForContactEvents($first['id']);
        $firstTrace = $probe->waitForTrace($first['id']);
        $firstProfile = $probe->waitForProfile($probe->traceId($firstTrace));

        $second = $submit('second');
        $secondEvents = $probe->waitForContactEvents($second['id']);
        $secondTrace = $probe->waitForTrace($second['id']);
        $secondProfile = $probe->waitForProfile($probe->traceId($secondTrace));

        expect($first['id'])->notToBe($second['id']);
        expect($probe->traceId($firstTrace))->notToBe($probe->traceId($secondTrace));

        $assertEvents($firstEvents, $first['id'], $first['email'], $second['id'], $second['email'], $probe->project);
        $assertEvents($secondEvents, $second['id'], $second['email'], $first['id'], $first['email'], $probe->project);

        $assertTrace($probe, $firstTrace, $first['id']);
        $assertTrace($probe, $secondTrace, $second['id']);

        $assertProfile($probe, $firstProfile, $probe->traceId($firstTrace));
        $assertProfile($probe, $secondProfile, $probe->traceId($secondTrace));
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
