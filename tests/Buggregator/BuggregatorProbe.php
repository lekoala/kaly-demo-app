<?php

declare(strict_types=1);

namespace App\Tests\Buggregator;

use App\Infrastructure\DatabaseConfig;
use App\Tests\Support\TestDatabase;
use Doctrine\DBAL\Connection;
use JsonException;
use Kaly\Core\App;
use Kaly\Di\Definitions;
use Kaly\Di\Injector;
use Kaly\Ex;
use Kaly\Tasks\Connection\DoctrineConnection;
use Kaly\Tasks\Store\PostgresTaskStore;
use Kaly\Tasks\TaskRegistry;
use Kaly\Tasks\Worker;
use Kaly\Tasks\WorkerOptions;
use Kaly\Test\TestClient;
use Kaly\Util\Assert;
use Kaly\Util\Json;
use Kaly\Util\Types;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Sentry\SentrySdk;
use Sentry\State\HubInterface;
use Throwable;

/**
 * A real application booted against a running Buggregator instance.
 *
 * Unlike Witness, this probe does not replace the mailer, SMS or CRM
 * adapters: it exists to prove that the standard protocols reach the server.
 */
final readonly class BuggregatorProbe
{
    /**
     * @param array<string, array{exists: bool, value: mixed}> $previousEnvironment
     */
    public function __construct(
        public App $app,
        public TestClient $client,
        public Connection $connection,
        public TestDatabase $database,
        public string $runId,
        public string $baseUrl,
        public string $project,
        private array $previousEnvironment,
        private HubInterface $previousHub,
        private bool $scopePushed,
    ) {}

    public static function boot(TestDatabase $database): self
    {
        $baseUrl = rtrim(self::env('BUGGREGATOR_URL'), '/');
        if ($baseUrl === '') {
            throw new RuntimeException('BUGGREGATOR_URL must point at a running Buggregator instance.');
        }

        $parts = parse_url($baseUrl);
        if ($parts === false || !isset($parts['host'])) {
            throw new RuntimeException('BUGGREGATOR_URL is not a valid URL.');
        }
        $host = $parts['host'];
        $port = $parts['port'] ?? 8000;
        $authority = $host . ':' . $port;
        $smtp = self::env('BUGGREGATOR_SMTP', $host . ':1025');
        $monolog = self::env('BUGGREGATOR_MONOLOG', $host . ':9913');
        $project = self::env('BUGGREGATOR_PROJECT', 'kaly-demo-app');
        $runId = bin2hex(random_bytes(8));

        $environment = [
            'SENTRY_DSN' => "http://sentry@{$authority}/{$project}",
            'SENTRY_TRACES_SAMPLE_RATE' => '1.0',
            'MONOLOG_SOCKET_URL' => "tcp://{$monolog}",
            'BUGGREGATOR_PROJECT' => $project,
            'MAILER_DSN' => "smtp://{$project}:any@{$smtp}",
            'SMS_ENDPOINT' => "{$baseUrl}/sms/twilio/{$project}",
            'SMS_FROM' => self::env('SMS_FROM', '+10000000000'),
            'CRM_ENDPOINT' => "{$baseUrl}/mock/crm/events",
            'CRM_PROJECT' => $project,
            'PROFILER_ENDPOINT' => "http://profiler:{$project}@{$authority}/api/profiler/store",
            'PROFILER_CLOCK' => 'wall',
            'PROFILER_SAMPLE_RATE' => '1.0',
        ];

        $previousEnvironment = self::snapshotEnvironment(array_keys($environment));
        $previousHub = SentrySdk::getCurrentHub();
        $scopePushed = false;

        try {
            foreach ($environment as $key => $value) {
                $_ENV[$key] = $value;
            }

            $database->reset();

            /** @var App $app */
            $app = require dirname(__DIR__, 2) . '/bootstrap.php';
            $app->configure(static function (Definitions $di) use ($database): void {
                $di->instance(DatabaseConfig::class, new DatabaseConfig($database->url()));
            });
            $app->boot();

            $hub = SentrySdk::getCurrentHub();
            $hub->pushScope();
            $scopePushed = true;
            $hub->configureScope(static function (\Sentry\State\Scope $scope) use ($runId): void {
                $scope->setTag('e2e_run_id', $runId);
            });

            return new self(
                $app,
                TestClient::for($app),
                $app->container()->get(Connection::class),
                $database,
                $runId,
                $baseUrl,
                $project,
                $previousEnvironment,
                $previousHub,
                $scopePushed,
            );
        } catch (Throwable $exception) {
            if ($scopePushed) {
                SentrySdk::getCurrentHub()->popScope();
            }
            SentrySdk::setCurrentHub($previousHub);
            self::restoreEnvironment($previousEnvironment);

            throw $exception;
        }
    }

    private static function env(string $key, string $default = ''): string
    {
        $value = $_ENV[$key] ?? getenv($key);

        return is_string($value) && $value !== '' ? $value : $default;
    }

    /**
     * @param list<string> $keys
     * @return array<string, array{exists: bool, value: mixed}>
     */
    private static function snapshotEnvironment(array $keys): array
    {
        $snapshot = [];
        foreach ($keys as $key) {
            $exists = array_key_exists($key, $_ENV);
            $snapshot[$key] = ['exists' => $exists, 'value' => $exists ? $_ENV[$key] : null];
        }

        return $snapshot;
    }

    /**
     * @param array<string, array{exists: bool, value: mixed}> $snapshot
     */
    private static function restoreEnvironment(array $snapshot): void
    {
        foreach ($snapshot as $key => $entry) {
            if ($entry['exists']) {
                $_ENV[$key] = $entry['value'];
            } else {
                unset($_ENV[$key]);
            }
        }
    }

    public function runWorker(): int
    {
        $connection = $this->database->newConnection();
        $injector = $this->app->container()->get(Injector::class);
        $logger = $this->app->container()->get(LoggerInterface::class);

        $worker = new Worker(
            new PostgresTaskStore(new DoctrineConnection($connection)),
            $this->app->container()->get(TaskRegistry::class),
            static fn(callable $task): mixed => $injector->invoke($task),
            $logger,
        );

        $processed = $worker->run(new WorkerOptions(
            queues: ['contact'],
            lease: 30,
            timeout: 0,
            sleepMs: 0,
            stopWhenEmpty: true,
        ));

        $connection->close();
        \Sentry\flush();

        return $processed;
    }

    public function shutdown(): void
    {
        try {
            $this->app->shutdown();
        } finally {
            if ($this->scopePushed) {
                SentrySdk::getCurrentHub()->popScope();
            }
            SentrySdk::setCurrentHub($this->previousHub);
            self::restoreEnvironment($this->previousEnvironment);
        }
    }

    public function lastContactId(): string
    {
        $id = $this->connection->fetchOne('SELECT id FROM contact_messages ORDER BY created_at DESC LIMIT 1');
        if (!is_string($id)) {
            throw new RuntimeException('No contact message was stored.');
        }

        return $id;
    }

    /**
     * Render the contact form to obtain a session-bound CSRF token.
     *
     * The probe client keeps the session cookie, exactly like a browser, so
     * the same booted application can accept the next POST.
     */
    public function csrfToken(): string
    {
        $body = (string) $this->client->request('GET', '/docs/contact')->response()->getBody();
        $matches = [];
        if (preg_match('/name="_csrf"[^>]*value="([^"]*)"/', $body, $matches) !== 1) {
            throw new RuntimeException('The contact form has no CSRF token.');
        }

        return html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function events(): array
    {
        $payload = $this->get('/api/events?window=all&limit=500');
        $data = Assert::isList($payload['data'] ?? null, 'Buggregator events response has no "data" list');

        $events = [];
        foreach (Types::arraysOf($data) as $index => $event) {
            $event = Assert::isMap($event, "Buggregator event #{$index} is not a JSON object");
            Assert::string($event['type'] ?? null, "Buggregator event #{$index} has no string type");
            $events[] = $event;
        }

        return $events;
    }

    /**
     * Group the events that carry this run's correlation id.
     *
     * Each event is checked on its own: an event from another execution never
     * counts, even when another event of the same type is present.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function contactEvents(string $correlationId): array
    {
        $groups = ['smtp' => [], 'sms' => [], 'monolog' => [], 'http-dump' => []];

        foreach ($this->events() as $event) {
            $type = Assert::string($event['type'] ?? null, 'A Buggregator event has no string type');
            if (!array_key_exists($type, $groups)) {
                continue;
            }
            if (!str_contains(Json::encode($event, JSON_UNESCAPED_SLASHES), $correlationId)) {
                continue;
            }

            $groups[$type][] = $event;
        }

        return $groups;
    }

    /**
     * Bounded polling for the four event channels of one contact submission.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function waitForContactEvents(string $correlationId, float $timeout = 15.0): array
    {
        $missing = [];
        $deadline = microtime(true) + $timeout;
        do {
            $groups = $this->contactEvents($correlationId);
            $missing = [];
            foreach (array_keys($groups) as $type) {
                if ($groups[$type] === []) {
                    $missing[] = $type;
                }
            }
            if ($missing === []) {
                return $groups;
            }
            usleep(100_000);
        } while (microtime(true) < $deadline);

        throw new RuntimeException(
            'Buggregator did not receive all events for ' . $correlationId . ' within ' . $timeout . 's. Missing: '
                . implode(', ', $missing),
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function traces(): array
    {
        $path = '/api/sentry/traces?window=all&limit=50&project=' . rawurlencode($this->project);
        $payload = $this->get($path);
        $data = Assert::isList($payload['data'] ?? null, 'Buggregator traces response has no "data" list');

        $traces = [];
        foreach (Types::arraysOf($data) as $index => $trace) {
            $trace = Assert::isMap($trace, "Buggregator trace #{$index} is not a JSON object");
            Assert::string($trace['trace_id'] ?? null, "Buggregator trace #{$index} has no trace_id");
            $traces[] = $trace;
        }

        return $traces;
    }

    /**
     * @return array<string, mixed>
     */
    public function trace(string $traceId): array
    {
        return $this->get('/api/sentry/traces/' . rawurlencode($traceId));
    }

    /**
     * @param array<string, mixed> $trace
     * @return list<array<string, mixed>>
     */
    public function spans(array $trace): array
    {
        $spans = Assert::isList($trace['spans'] ?? null, 'A Sentry trace has no spans list');

        $result = [];
        foreach (Types::arraysOf($spans) as $index => $span) {
            $result[] = Assert::isMap($span, "Sentry span #{$index} is not a JSON object");
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $trace
     */
    public function traceId(array $trace): string
    {
        return Assert::string($trace['trace_id'] ?? null, 'A Sentry trace has no trace_id');
    }

    /**
     * Find the trace whose spans carry this run's correlation id.
     *
     * @return array<string, mixed>
     */
    public function waitForTrace(string $correlationId, float $timeout = 15.0): array
    {
        $deadline = microtime(true) + $timeout;
        do {
            foreach ($this->traces() as $trace) {
                $detail = $this->trace($this->traceId($trace));
                foreach ($this->spans($detail) as $span) {
                    $attributes = Assert::isMap($span['attributes'] ?? [], 'A Sentry span has no attributes object');
                    if (Types::stringOrNull($attributes['correlation_id'] ?? null) === $correlationId) {
                        return $detail;
                    }
                }
            }
            usleep(100_000);
        } while (microtime(true) < $deadline);

        throw new RuntimeException(
            'Buggregator did not receive a trace for ' . $correlationId . ' within ' . $timeout . 's.',
        );
    }

    /**
     * Find the profile attached to one trace.
     *
     * @return array<string, mixed>
     */
    public function waitForProfile(string $traceId, float $timeout = 15.0): array
    {
        $deadline = microtime(true) + $timeout;
        do {
            foreach ($this->events() as $event) {
                if (Assert::string($event['type'] ?? null, 'A Buggregator event has no string type') !== 'profiler') {
                    continue;
                }

                $payload = Assert::isMap($event['payload'] ?? null, 'A Buggregator profiler event has no payload');
                $tags = Assert::isMap($payload['tags'] ?? [], 'A Buggregator profiler event has no tags');
                if (Types::stringOrNull($tags['trace_id'] ?? null) === $traceId) {
                    return $event;
                }
            }
            usleep(100_000);
        } while (microtime(true) < $deadline);

        throw new RuntimeException(
            'Buggregator did not receive a profile for trace ' . $traceId . ' within ' . $timeout . 's.',
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function exceptions(): array
    {
        $path = '/api/sentry/exceptions?window=all&limit=50&grouped=false&project=' . rawurlencode($this->project);
        $payload = $this->get($path);
        $data = Assert::isList($payload['data'] ?? null, 'Buggregator exceptions response has no "data" list');

        $exceptions = [];
        foreach (Types::arraysOf($data) as $index => $exception) {
            $exception = Assert::isMap($exception, "Buggregator exception #{$index} is not a JSON object");
            Assert::string($exception['event_id'] ?? null, "Buggregator exception #{$index} has no event_id");
            $exceptions[] = $exception;
        }

        return $exceptions;
    }

    /**
     * @return array<string, string>
     */
    public function exceptionTags(string $eventId): array
    {
        $detail = $this->get('/api/sentry/exceptions/' . rawurlencode($eventId));
        $payload = Assert::isMap($detail['payload'] ?? null, "Sentry exception {$eventId} has no payload object");
        $source = Assert::isMap($payload['tags'] ?? [], "Sentry exception {$eventId} has no tags object");
        $tags = [];

        foreach (array_keys($source) as $name) {
            $value = Types::stringOrNull($source[$name]);
            if ($value !== null) {
                $tags[$name] = $value;
            }
        }

        return $tags;
    }

    /**
     * Bounded polling: Buggregator stores events asynchronously.
     *
     * @param callable(list<array<string, mixed>>): bool $predicate
     * @return list<array<string, mixed>>
     */
    public function waitForEvents(callable $predicate, float $timeout = 15.0): array
    {
        $deadline = microtime(true) + $timeout;
        do {
            $events = $this->events();
            if ($predicate($events)) {
                return $events;
            }
            usleep(100_000);
        } while (microtime(true) < $deadline);

        throw new RuntimeException('Buggregator did not receive the expected events within ' . $timeout . 's.');
    }

    /**
     * @param callable(list<array<string, mixed>>): bool $predicate
     * @return list<array<string, mixed>>
     */
    public function waitForExceptions(callable $predicate, float $timeout = 15.0): array
    {
        $deadline = microtime(true) + $timeout;
        do {
            $exceptions = $this->exceptions();
            if ($predicate($exceptions)) {
                return $exceptions;
            }
            usleep(100_000);
        } while (microtime(true) < $deadline);

        throw new RuntimeException(
            'Buggregator did not receive the expected Sentry exceptions within ' . $timeout . 's.',
        );
    }

    /**
     * @param callable(array<string, mixed>): bool $predicate
     * @return array<string, mixed>
     */
    public function waitFor(string $path, callable $predicate, float $timeout = 15.0): array
    {
        $deadline = microtime(true) + $timeout;
        do {
            $payload = $this->get($path);
            if ($predicate($payload)) {
                return $payload;
            }
            usleep(100_000);
        } while (microtime(true) < $deadline);

        throw new RuntimeException('Buggregator did not return the expected payload for ' . $path);
    }

    /**
     * @return array<string, mixed>
     */
    public function get(string $path): array
    {
        $raw = @file_get_contents($this->baseUrl . $path);
        if ($raw === false) {
            throw new RuntimeException('Cannot read Buggregator endpoint ' . $path);
        }

        try {
            return Assert::isMap(Json::decodeMap($raw), "Buggregator response for {$path} is not a JSON object");
        } catch (Ex|JsonException $exception) {
            throw new RuntimeException(
                "Buggregator response for {$path} is not a valid JSON object: {$exception->getMessage()}",
                0,
                $exception,
            );
        }
    }
}
