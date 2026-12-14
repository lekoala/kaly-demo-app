<?php

declare(strict_types=1);

namespace App\Tests;

use App\Infrastructure\DatabaseConfig;
use App\Notifications\CrmNotifier;
use App\Notifications\SmsSender;
use App\Tests\Support\RecordingCrmNotifier;
use App\Tests\Support\RecordingMailer;
use App\Tests\Support\RecordingSmsSender;
use App\Tests\Support\RequestRecorder;
use App\Tests\Support\SuspendingProbe;
use App\Tests\Support\TestDatabase;
use Doctrine\DBAL\Connection;
use Kaly\Core\App;
use Kaly\Mago\Attribute\TestOnly;
use Kaly\Di\Definitions;
use Kaly\Di\Injector;
use Kaly\Tasks\Connection\DoctrineConnection;
use Kaly\Tasks\Store\PostgresTaskStore;
use Kaly\Tasks\TaskRegistry;
use Kaly\Tasks\Worker;
use Kaly\Tasks\WorkerOptions;
use Kaly\Test\TestClient;
use Psr\Log\NullLogger;
use Symfony\Component\Mailer\MailerInterface;

/**
 * One booted application per test, on a reset database.
 *
 * The test client drives the real kernel; the mailer, SMS and CRM boundaries
 * are replaced, so container bindings, routing, persistence and the task
 * worker are exercised as in production.
 */
#[TestOnly]
final readonly class Witness
{
    public function __construct(
        public App $app,
        public TestClient $client,
        public RecordingMailer $mailer,
        public RecordingSmsSender $sms,
        public RecordingCrmNotifier $crm,
        public Connection $connection,
        public SuspendingProbe $probe,
        public RequestRecorder $requests,
        public TestDatabase $database,
    ) {}

    public static function boot(TestDatabase $database, SuspendingProbe $probe): self
    {
        $database->reset();

        $mailer = new RecordingMailer();
        $sms = new RecordingSmsSender();
        $crm = new RecordingCrmNotifier();
        $requests = new RequestRecorder();

        /** @var App $app */
        $app = require dirname(__DIR__) . '/bootstrap.php';
        $app->configure(static function (Definitions $di) use ($mailer, $sms, $crm, $database): void {
            // The application reads DATABASE_URL at the composition root; the
            // worker-specific database is injected here instead of mutating
            // the process environment.
            $di->instance(DatabaseConfig::class, new DatabaseConfig($database->url()));
            $di->rebind(MailerInterface::class, $mailer);
            $di->rebind(SmsSender::class, $sms);
            $di->rebind(CrmNotifier::class, $crm);
        });
        $app->middleware()->routed($probe);
        $app->middleware()->routed($requests);

        $app->boot();
        $connection = $app->container()->get(Connection::class);

        return new self($app, TestClient::for($app), $mailer, $sms, $crm, $connection, $probe, $requests, $database);
    }

    public function shutdown(): void
    {
        $this->app->shutdown();
    }

    public function body(string $path, string $method = 'GET'): string
    {
        return (string) $this->client->request($method, $path)->response()->getBody();
    }

    /**
     * Read the masked CSRF token the contact form rendered.
     *
     * The test client keeps the session cookie, so the token stays valid for
     * the next POST from the same Witness.
     */
    public function csrfToken(string $path = '/docs/contact'): string
    {
        $body = $this->body($path);
        $matches = [];
        if (preg_match('/name="_csrf"[^>]*value="([^"]*)"/', $body, $matches) !== 1) {
            throw new \RuntimeException("No CSRF token found on {$path}");
        }

        return html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Run one real worker cycle on its own connection.
     *
     * The worker lives in the test process so the recording mailer is
     * observable, but it owns a separate connection exactly like the
     * production script.
     */
    public function runWorker(): int
    {
        $connection = $this->database->newConnection();
        $injector = $this->app->container()->get(Injector::class);

        $worker = new Worker(
            new PostgresTaskStore(new DoctrineConnection($connection)),
            $this->app->container()->get(TaskRegistry::class),
            static fn(callable $task): mixed => $injector->invoke($task),
            new NullLogger(),
        );

        $processed = $worker->run(new WorkerOptions(
            queues: ['contact'],
            lease: 30,
            timeout: 0,
            sleepMs: 0,
            stopWhenEmpty: true,
        ));

        $connection->close();

        return $processed;
    }
}
