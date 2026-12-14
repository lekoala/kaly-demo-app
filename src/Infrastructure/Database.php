<?php

declare(strict_types=1);

namespace App\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;

/**
 * The application's PostgreSQL connection.
 *
 * A DBAL connection is sequential-safe and may be shared, as documented in
 * Kaly's persistence guide. A worker process uses its own connection; a
 * long-lived concurrent runtime must not share it across Fibers.
 */
final class Database
{
    public const string DEFAULT_DSN = 'postgresql://kaly:kaly@127.0.0.1:55433/kaly_demo_app';

    public static function connect(string $dsn): Connection
    {
        return DriverManager::getConnection(self::parameters($dsn));
    }

    /**
     * @return array{driver: 'pdo_pgsql', dbname?: string, host?: string, port?: int, user?: string, password?: string}
     */
    public static function parameters(string $dsn): array
    {
        /** @var array{driver: 'pdo_pgsql', dbname?: string, host?: string, port?: int, user?: string, password?: string} $parameters */
        $parameters = new DsnParser([
            'postgres' => 'pdo_pgsql',
            'postgresql' => 'pdo_pgsql',
        ])->parse($dsn);

        return $parameters;
    }

    /**
     * The same server, another database: used to create the test database.
     *
     * @return array{driver: 'pdo_pgsql', dbname: string, host?: string, port?: int, user?: string, password?: string}
     */
    public static function administrativeParameters(string $dsn): array
    {
        $parameters = self::parameters($dsn);
        $parameters['dbname'] = 'postgres';

        return $parameters;
    }
}
