<?php

declare(strict_types=1);

use App\Infrastructure\Migrations;
use Doctrine\DBAL\Connection;

require dirname(__DIR__) . '/vendor/autoload.php';

$app = require dirname(__DIR__) . '/bootstrap.php';
$app->boot();

/** @var Connection $connection */
$connection = $app->container()->get(Connection::class);

Migrations::migrate($connection);

fwrite(STDOUT, "Migrations applied.\n");
