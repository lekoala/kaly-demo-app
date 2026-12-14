<?php

declare(strict_types=1);

namespace Docs\Guide;

/**
 * The static guides of the documentation module.
 *
 * Only CMS pages come from the database; a guide is deliberately plain code,
 * so the demo shows both a code-owned and a data-owned route source.
 */
final class GuideRepository
{
    /**
     * @var array<string,array{title:string,summary:string,body:string}>
     */
    private const array GUIDES = [
        'getting-started' => [
            'title' => 'Getting started',
            'summary' => 'Boot the application, migrate the database and read the first page.',
            'body' => '<p>Install the dependencies, start PostgreSQL, run <code>composer migrate</code>, then serve the application with <code>composer serve</code>.</p>',
        ],
        'deploying' => [
            'title' => 'Deploying',
            'summary' => 'Run the migrations, the FrankenPHP worker and the task worker.',
            'body' => '<p>Migrations and the web process are deployed together. The task worker is a separate process, restarted by its supervisor after <code>maxRuntime</code>.</p>',
        ],
    ];

    /**
     * @return array<string,array{title:string,summary:string,body:string}>
     */
    public function all(): array
    {
        return self::GUIDES;
    }

    /**
     * @return array{title:string,summary:string,body:string}|null
     */
    public function find(string $slug): ?array
    {
        return self::GUIDES[$slug] ?? null;
    }
}
