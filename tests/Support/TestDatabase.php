<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Infrastructure\Database;
use App\Infrastructure\DatabaseConfig;
use App\Infrastructure\Fixtures;
use App\Infrastructure\Migrations;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Kaly\Util\Env;

/**
 * The disposable test database.
 *
 * `prepare()` runs once per PHPUnit process: it creates the database if
 * needed, drops and recreates the public schema, runs the migrations and
 * seeds content. Each test then truncates and seeds again.
 *
 * This is deliberately not a transaction rollback: an HTTP request commits,
 * the task worker opens its own connection, and a mailer or any external
 * effect is outside the transaction. Resetting rows is the only reset that
 * covers what the witness actually exercises.
 */
final class TestDatabase
{
    private static ?Connection $connection = null;

    public static function prepare(): void
    {
        $dsn = self::dsn();
        self::createDatabaseIfMissing($dsn);

        $connection = Database::connect($dsn);
        Migrations::resetSchema($connection);
        Migrations::migrate($connection);
        Fixtures::seed($connection);

        self::$connection = $connection;
    }

    public static function connection(): Connection
    {
        return self::$connection ??= Database::connect(self::dsn());
    }

    public static function newConnection(): Connection
    {
        return Database::connect(self::dsn());
    }

    public static function reset(): void
    {
        $connection = self::connection();
        Fixtures::truncate($connection);
        Fixtures::seed($connection);
    }

    public static function dsn(): string
    {
        return Env::getString('DATABASE_URL', DatabaseConfig::DEFAULT_URL);
    }

    private static function createDatabaseIfMissing(string $dsn): void
    {
        $parameters = Database::parameters($dsn);
        $name = (string) ($parameters['dbname'] ?? '');
        if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
            throw new \RuntimeException("The test database name '{$name}' is not a plain identifier");
        }

        $admin = DriverManager::getConnection(Database::administrativeParameters($dsn));
        $exists = $admin->fetchOne('SELECT 1 FROM pg_database WHERE datname = ?', [$name]);
        if ($exists === false) {
            $admin->executeStatement('CREATE DATABASE "' . $name . '"');
        }
        $admin->close();
    }
}
