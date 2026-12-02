<?php

declare(strict_types=1);

use App\Infrastructure\Migrations;
use Doctrine\DBAL\Connection;
use Kaly\Core\App;

require dirname(__DIR__) . '/vendor/autoload.php';

/** @var App $app */
$app = require dirname(__DIR__) . '/bootstrap.php';
$app->boot();

$connection = $app->container()->get(Connection::class);

Migrations::migrate($connection);

fwrite(STDOUT, "Migrations applied.\n");
