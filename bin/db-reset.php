<?php

declare(strict_types=1);

use App\Infrastructure\Fixtures;
use App\Infrastructure\Migrations;
use Doctrine\DBAL\Connection;

require dirname(__DIR__) . '/vendor/autoload.php';

if (!in_array('--force', $_SERVER['argv'] ?? [], true)) {
    fwrite(STDERR, "This destroys the public schema. Pass --force to continue.\n");
    exit(1);
}

$app = require dirname(__DIR__) . '/bootstrap.php';
$app->boot();

/** @var Connection $connection */
$connection = $app->container()->get(Connection::class);

Migrations::resetSchema($connection);
Migrations::migrate($connection);
Fixtures::seed($connection);

fwrite(STDOUT, "Database reset: schema, migrations and seed data.\n");
