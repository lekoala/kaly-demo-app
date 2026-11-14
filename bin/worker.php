<?php

declare(strict_types=1);

use App\Infrastructure\Database;
use Doctrine\DBAL\Connection;
use Kaly\Core\App;
use Kaly\Di\Injector;
use Kaly\Tasks\Connection\DoctrineConnection;
use Kaly\Tasks\Store\PostgresTaskStore;
use Kaly\Tasks\TaskRegistry;
use Kaly\Tasks\Worker;
use Kaly\Tasks\WorkerOptions;
use Kaly\Util\Env;

require dirname(__DIR__) . '/vendor/autoload.php';

/** @var App $app */
$app = require dirname(__DIR__) . '/bootstrap.php';
$app->boot();
$container = $app->container();

// The worker always uses its own connection to the queue database, even when
// that database is the application one. This is what lets it reserve tasks
// without an open HTTP transaction.
$connection = Database::connect(Env::getString('DATABASE_URL', Database::DEFAULT_DSN));

$worker = new Worker(
    new PostgresTaskStore(new DoctrineConnection($connection)),
    $container->get(TaskRegistry::class),
    $container->get(Injector::class)->invoke(...),
    $container->get(Psr\Log\LoggerInterface::class),
);

$processed = $worker->run(new WorkerOptions(
    queues: Env::getList('WORKER_QUEUES', ['contact']),
    lease: Env::getInt('WORKER_LEASE', 300),
    timeout: Env::getInt('WORKER_TIMEOUT', 240),
    sleepMs: Env::getInt('WORKER_SLEEP_MS', 1000),
    stopWhenEmpty: Env::getBool('WORKER_STOP_WHEN_EMPTY', false),
));

fwrite(STDOUT, "Worker stopped after {$processed} task(s).\n");
