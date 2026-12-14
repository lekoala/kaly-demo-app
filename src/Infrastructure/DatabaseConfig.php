<?php

declare(strict_types=1);

namespace App\Infrastructure;

/**
 * The database connection string, read from `DATABASE_URL`.
 *
 * The parameter name is the configuration name: `EnvParameters` maps
 * `$url` to `DATABASE_URL`. Keep the environment variable and the
 * constructor parameter aligned so the composition root stays searchable.
 */
final readonly class DatabaseConfig
{
    public const string DEFAULT_URL = 'postgresql://kaly:kaly@127.0.0.1:55433/kaly_demo_app';

    public function __construct(
        public string $url = self::DEFAULT_URL,
    ) {}
}
