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
use Kaly\Tests\Resource\WorkerContext;
use Kaly\Util\Env;
use RuntimeException;
use Throwable;

/**
 * The disposable test database, one per kaly-tests worker.
 *
 * A worker scope shares immutable preparation, not external state. The name is
 * therefore derived from the run id and the worker id: two workers of one run,
 * or two concurrent runs, never touch the same PostgreSQL database. The
 * database is migrated and seeded once, reset between cases, and dropped when
 * the worker resource is released.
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
        private string $url,
        private string $name,
        private string $administrativeUrl,
    ) {}

    public static function prepare(WorkerContext $context): self
    {
        $base = Env::getString('DATABASE_URL', DatabaseConfig::DEFAULT_URL);
        $name = self::nameFor($base, $context);
        $url = self::withDatabaseName($base, $name);

        self::createDatabaseIfMissing($url);

        try {
            $connection = Database::connect($url);
            Migrations::resetSchema($connection);
            Migrations::migrate($connection);
            Fixtures::seed($connection, new DateTimeImmutable());
        } catch (Throwable $exception) {
            self::dropDatabase($base, $name);

            throw $exception;
        }

        return new self($connection, $url, $name, $base);
    }

    public function url(): string
    {
        return $this->url;
    }

    public function newConnection(): Connection
    {
        return Database::connect($this->url);
    }

    public function reset(): void
    {
        Fixtures::truncate($this->connection);
        Fixtures::seed($this->connection, new DateTimeImmutable());
    }

    public function drop(): void
    {
        $this->connection->close();
        self::dropDatabase($this->administrativeUrl, $this->name);
    }

    private static function nameFor(string $base, WorkerContext $context): string
    {
        $parameters = Database::parameters($base);
        $baseName = $parameters['dbname'] ?? 'kaly_demo_app_test';
        $run = preg_replace('/[^a-z0-9_]/', '', strtolower($context->run->id)) ?: 'run';

        $name = sprintf('%s_r%s_w%d', $baseName, substr($run, 0, 12), $context->id);
        if (strlen($name) > 63) {
            $name = substr($name, 0, 63);
        }

        if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
            throw new RuntimeException("The test database name '{$name}' is not a plain identifier");
        }

        return $name;
    }

    private static function withDatabaseName(string $base, string $name): string
    {
        $parts = parse_url($base);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            throw new RuntimeException('DATABASE_URL is not a valid URL');
        }

        $authority = $parts['host'];
        if (isset($parts['port'])) {
            $authority .= ':' . $parts['port'];
        }
        if (isset($parts['user'])) {
            $user = $parts['user'];
            if (isset($parts['pass'])) {
                $user .= ':' . $parts['pass'];
            }
            $authority = $user . '@' . $authority;
        }

        return $parts['scheme'] . '://' . $authority . '/' . $name;
    }

    private static function createDatabaseIfMissing(string $url): void
    {
        $parameters = Database::parameters($url);
        $name = $parameters['dbname'] ?? '';
        if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
            throw new RuntimeException("The test database name '{$name}' is not a plain identifier");
        }

        $admin = DriverManager::getConnection(Database::administrativeParameters($url));
        $exists = $admin->fetchOne('SELECT 1 FROM pg_database WHERE datname = ?', [$name]);
        if ($exists === false) {
            $admin->executeStatement('CREATE DATABASE "' . $name . '"');
        }
        $admin->close();
    }

    private static function dropDatabase(string $administrativeUrl, string $name): void
    {
        $admin = DriverManager::getConnection(Database::administrativeParameters($administrativeUrl));
        $admin->executeStatement('DROP DATABASE IF EXISTS "' . $name . '" WITH (FORCE)');
        $admin->close();
    }
}
