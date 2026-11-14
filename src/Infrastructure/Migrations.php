<?php

declare(strict_types=1);

namespace App\Infrastructure;

use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Psr\Log\NullLogger;

/**
 * Runs the Doctrine Migrations suite without a console bundle.
 *
 * The version table is the ordinary Doctrine one, so the official CLI
 * (`vendor/bin/doctrine-migrations`) can inspect the same state.
 */
final class Migrations
{
    public static function path(): string
    {
        return dirname(__DIR__, 2) . '/migrations';
    }

    public static function migrate(Connection $connection): void
    {
        $loader = new ConfigurationArray([
            'migrations_paths' => [
                'App\Migrations' => self::path(),
            ],
            'all_or_nothing' => true,
            'transactional' => true,
        ]);

        $factory = DependencyFactory::fromConnection(
            $loader,
            new ExistingConnection($connection),
            new NullLogger(),
        );

        $factory->getMetadataStorage()->ensureInitialized();

        $latest = $factory->getVersionAliasResolver()->resolveVersionAlias('latest');
        $plan = $factory->getMigrationPlanCalculator()->getPlanUntilVersion($latest);

        $factory->getMigrator()->migrate($plan, (new MigratorConfiguration())->setAllOrNothing(true));
    }

    /**
     * Drop and recreate the public schema: the reproducible reset of a
     * disposable development or test database.
     *
     * @throws Exception
     */
    public static function resetSchema(Connection $connection): void
    {
        $connection->executeStatement('DROP SCHEMA IF EXISTS public CASCADE');
        $connection->executeStatement('CREATE SCHEMA public');
    }
}
