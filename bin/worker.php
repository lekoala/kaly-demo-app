<?php

declare(strict_types=1);

use App\Infrastructure\Database;
use App\Infrastructure\DatabaseConfig;
use App\Worker\WorkerConfig;
use Doctrine\DBAL\Connection;
use Kaly\Core\App;
use Kaly\Di\Injector;
use Kaly\Tasks\Connection\DoctrineConnection;
use Kaly\Tasks\Store\PostgresTaskStore;
use Kaly\Tasks\TaskRegistry;
use Kaly\Tasks\Worker;
use Psr\Log\LoggerInterface;

require dirname(__DIR__) . '/vendor/autoload.php';

/** @var App $app */
$app = require dirname(__DIR__) . '/bootstrap.php';
$app->boot();
$container = $app->container();

// The worker always uses its own connection to the queue database, even when
// that database is the application one. This is what lets it reserve tasks
// without an open HTTP transaction.
$databaseConfig = $container->get(DatabaseConfig::class);
$connection = Database::connect($databaseConfig->url);

$registry = $container->get(TaskRegistry::class);
$injector = $container->get(Injector::class);
$logger = $container->get(LoggerInterface::class);
$workerConfig = $container->get(WorkerConfig::class);

$worker = new Worker(
    new PostgresTaskStore(new DoctrineConnection($connection)),
    $registry,
    static function (callable $task) use ($injector): mixed {
        try {
            return $injector->invoke($task);
        } finally {
            \Sentry\flush();
        }
    },
    $logger,
);

$processed = $worker->run($workerConfig->options());

fwrite(STDOUT, "Worker stopped after {$processed} task(s).\n");
