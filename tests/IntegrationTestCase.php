<?php

declare(strict_types=1);

namespace App\Tests;

use App\Tests\Support\RecordingMailer;
use App\Tests\Support\TestDatabase;
use Doctrine\DBAL\Connection;
use Kaly\Core\App;
use Kaly\Di\Definitions;
use Kaly\Di\Injector;
use Kaly\Tasks\Connection\DoctrineConnection;
use Kaly\Tasks\Store\PostgresTaskStore;
use Kaly\Tasks\TaskRegistry;
use Kaly\Tasks\Worker;
use Kaly\Tasks\WorkerOptions;
use Kaly\Test\TestClient;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Mailer\MailerInterface;

/**
 * One booted application per test, on a reset database.
 *
 * The test client drives the real kernel; the mailer is the only boundary
 * replaced, so container bindings, routing, persistence and the task worker
 * are exercised as in production.
 */
abstract class IntegrationTestCase extends TestCase
{
    protected App $app;

    protected TestClient $client;

    protected RecordingMailer $mailer;

    protected function setUp(): void
    {
        parent::setUp();

        TestDatabase::reset();

        $this->mailer = new RecordingMailer();

        /** @var App $app */
        $app = require dirname(__DIR__) . '/bootstrap.php';
        $app->configure(function (Definitions $di): void {
            $di->rebind(MailerInterface::class, $this->mailer);
        });

        $this->configureApp($app);

        $this->app = $app->boot();
        $this->client = TestClient::for($this->app);
    }

    protected function tearDown(): void
    {
        if (isset($this->app)) {
            $this->app->shutdown();
        }
        parent::tearDown();
    }

    /**
     * A hook for tests that must register middleware before boot.
     */
    protected function configureApp(App $app): void
    {
    }

    protected function connection(): Connection
    {
        return $this->app->container()->get(Connection::class);
    }

    /**
     * Run one real worker cycle on its own connection.
     *
     * The worker lives in the test process so the recording mailer is
     * observable, but it owns a separate connection exactly like the
     * production script.
     */
    protected function runWorker(): int
    {
        $connection = TestDatabase::newConnection();

        $worker = new Worker(
            new PostgresTaskStore(new DoctrineConnection($connection)),
            $this->app->container()->get(TaskRegistry::class),
            $this->app->container()->get(Injector::class)->invoke(...),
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

    protected function body(string $path, string $method = 'GET'): string
    {
        return (string) $this->client->request($method, $path)->response()->getBody();
    }
}
