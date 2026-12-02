<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Infrastructure\Database;
use App\Infrastructure\DatabaseConfig;
use App\Infrastructure\Fixtures;
use App\Infrastructure\Migrations;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Kaly\Util\Env;

/**
 * The disposable test database, prepared once per kaly-tests worker.
 *
 * `prepare()` creates the database if needed, drops and recreates the public
 * schema, runs the migrations and seeds content. Each test then truncates and
 * seeds again through `reset()`.
 *
 * This is deliberately not a transaction rollback: an HTTP request commits,
 * the task worker opens its own connection, and a mailer or any external
 * effect is outside the transaction. Resetting rows is the only reset that
 * covers what the demo app actually exercises.
 */
final readonly class TestDatabase
{
    private function __construct(
        private Connection $connection,
    ) {
    }

    public static function prepare(): self
    {
        $dsn = self::dsn();
        self::createDatabaseIfMissing($dsn);

        $connection = Database::connect($dsn);
        Migrations::resetSchema($connection);
        Migrations::migrate($connection);
        Fixtures::seed($connection, new DateTimeImmutable());

        return new self($connection);
    }

    public function newConnection(): Connection
    {
        return Database::connect(self::dsn());
    }

    public function reset(): void
    {
        Fixtures::truncate($this->connection);
        Fixtures::seed($this->connection, new DateTimeImmutable());
    }

    public static function dsn(): string
    {
        return Env::getString('DATABASE_URL', DatabaseConfig::DEFAULT_URL);
    }

    private static function createDatabaseIfMissing(string $dsn): void
    {
        $parameters = Database::parameters($dsn);
        $name = $parameters['dbname'] ?? '';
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
