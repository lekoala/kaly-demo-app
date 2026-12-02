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
 * Creation is strict: a name that already exists is an error, not a database
 * to reuse. Only the database this resource created is ever dropped.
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
        self::assertNoDatabaseOverride($base);
        $name = self::databaseName($base, $context->run->id, $context->id);
        $url = self::withDatabaseName($base, $name);

        // DBAL merges query options after the path parameters. A dbname in
        // the options would silently target another database than the one
        // this resource creates and owns. Verify the resolved target before
        // any destructive step.
        $parameters = Database::parameters($url);
        if (($parameters['dbname'] ?? null) !== $name) {
            throw new RuntimeException('The test database DSN does not target the expected database');
        }

        $created = false;

        try {
            self::createDatabase($url);
            $created = true;

            $connection = Database::connect($url);
            Migrations::resetSchema($connection);
            Migrations::migrate($connection);
            Fixtures::seed($connection, new DateTimeImmutable());
        } catch (Throwable $exception) {
            // Only a database this call created belongs to this resource. A
            // pre-existing name failed before ownership, so it is left alone.
            if ($created) {
                self::dropDatabase($base, $name);
            }

            throw $exception;
        }

        return new self($connection, $url, $name, $base);
    }

    public function name(): string
    {
        return $this->name;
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

    public static function databaseName(string $base, string $runId, int $workerId): string
    {
        $parameters = Database::parameters($base);
        $baseName = $parameters['dbname'] ?? 'kaly_demo_app_test';
        $run = preg_replace('/[^a-z0-9_]/', '', strtolower($runId)) ?: 'run';

        // The run and worker suffix is never truncated: it carries the
        // isolation and ownership. Only the descriptive prefix may shrink.
        $suffix = sprintf('_r%s_w%d', $run, $workerId);
        if (strlen($suffix) >= 63) {
            throw new RuntimeException("The test database suffix '{$suffix}' is too long");
        }

        $name = substr($baseName, 0, 63 - strlen($suffix)) . $suffix;
        if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
            throw new RuntimeException("The test database name '{$name}' is not a plain identifier");
        }

        return $name;
    }

    public static function withDatabaseName(string $base, string $name): string
    {
        self::assertNoDatabaseOverride($base);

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

        // Keep the connection options of the original DSN: sslmode,
        // application_name, connect_timeout and anything else in the query.
        $query = isset($parts['query']) ? '?' . $parts['query'] : '';
        $fragment = isset($parts['fragment']) ? '#' . $parts['fragment'] : '';

        return $parts['scheme'] . '://' . $authority . '/' . $name . $query . $fragment;
    }

    public static function exists(string $name): bool
    {
        $base = Env::getString('DATABASE_URL', DatabaseConfig::DEFAULT_URL);
        $admin = DriverManager::getConnection(Database::administrativeParameters($base));

        try {
            return $admin->fetchOne('SELECT 1 FROM pg_database WHERE datname = ?', [$name]) !== false;
        } finally {
            $admin->close();
        }
    }

    private static function assertNoDatabaseOverride(string $url): void
    {
        $parts = parse_url($url);
        if ($parts === false || !isset($parts['query'])) {
            return;
        }

        $query = [];
        parse_str($parts['query'], $query);
        if (array_key_exists('dbname', $query)) {
            throw new RuntimeException(
                'DATABASE_URL must not set dbname in its query options; the worker name is authoritative',
            );
        }
    }

    private static function createDatabase(string $url): void
    {
        $parameters = Database::parameters($url);
        $name = $parameters['dbname'] ?? '';
        if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
            throw new RuntimeException("The test database name '{$name}' is not a plain identifier");
        }

        $admin = DriverManager::getConnection(Database::administrativeParameters($url));

        try {
            $admin->executeStatement('CREATE DATABASE "' . $name . '"');
        } catch (Throwable $exception) {
            throw new RuntimeException(
                "The test database '{$name}' already exists or could not be created",
                0,
                $exception,
            );
        } finally {
            $admin->close();
        }
    }

    private static function dropDatabase(string $administrativeUrl, string $name): void
    {
        $admin = DriverManager::getConnection(Database::administrativeParameters($administrativeUrl));
        $admin->executeStatement('DROP DATABASE IF EXISTS "' . $name . '" WITH (FORCE)');
        $admin->close();
    }
}
