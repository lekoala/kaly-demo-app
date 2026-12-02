<?php

declare(strict_types=1);

namespace App\Tests\Buggregator;

use App\Tests\Support\TestDatabase;
use Doctrine\DBAL\Connection;
use JsonException;
use Kaly\Core\App;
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

/**
 * A real application booted against a running Buggregator instance.
 *
 * Unlike Witness, this probe does not replace the mailer, SMS or CRM
 * adapters: it exists to prove that the standard protocols reach the server.
 */
final readonly class BuggregatorProbe
{
    public function __construct(
        public App $app,
        public TestClient $client,
        public Connection $connection,
        public TestDatabase $database,
        public string $runId,
        public string $baseUrl,
        public string $project,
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
        $project = self::env('BUGGREGATOR_PROJECT', 'kaly-witness');

        $_ENV['SENTRY_DSN'] = "http://sentry@{$authority}/{$project}";
        $_ENV['SENTRY_TRACES_SAMPLE_RATE'] = '1.0';
        $_ENV['MONOLOG_SOCKET_URL'] = "tcp://{$monolog}";
        $_ENV['BUGGREGATOR_PROJECT'] = $project;
        $_ENV['MAILER_DSN'] = "smtp://{$project}:any@{$smtp}";
        $_ENV['SMS_ENDPOINT'] = "{$baseUrl}/sms/twilio/{$project}";
        $_ENV['SMS_FROM'] = self::env('SMS_FROM', '+10000000000');
        $_ENV['CRM_ENDPOINT'] = "{$baseUrl}/mock/crm/events";
        $_ENV['CRM_PROJECT'] = $project;
        $_ENV['PROFILER_ENDPOINT'] = "http://profiler:{$project}@{$authority}/api/profiler/store";
        $_ENV['PROFILER_CLOCK'] = 'wall';
        $_ENV['PROFILER_SAMPLE_RATE'] = '1.0';

        $runId = bin2hex(random_bytes(8));
        $database->reset();

        /** @var App $app */
        $app = require dirname(__DIR__, 2) . '/bootstrap.php';
        $app->boot();

        \Sentry\configureScope(static function (\Sentry\State\Scope $scope) use ($runId): void {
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
        );
    }

    private static function env(string $key, string $default = ''): string
    {
        $value = $_ENV[$key] ?? getenv($key);

        return is_string($value) && $value !== '' ? $value : $default;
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
        $this->app->shutdown();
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
