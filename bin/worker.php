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

require dirname(__DIR__) . '/vendor/autoload.php';

/** @var App $app */
$app = require dirname(__DIR__) . '/bootstrap.php';
$app->boot();
$container = $app->container();

// The worker always uses its own connection to the queue database, even when
// that database is the application one. This is what lets it reserve tasks
// without an open HTTP transaction.
$connection = Database::connect($container->get(DatabaseConfig::class)->url);

$worker = new Worker(
    new PostgresTaskStore(new DoctrineConnection($connection)),
    $container->get(TaskRegistry::class),
    $container->get(Injector::class)->invoke(...),
    $container->get(Psr\Log\LoggerInterface::class),
);

$processed = $worker->run($container->get(WorkerConfig::class)->options());

fwrite(STDOUT, "Worker stopped after {$processed} task(s).\n");
