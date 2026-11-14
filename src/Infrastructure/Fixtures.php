<?php

declare(strict_types=1);

namespace App\Infrastructure;

use Doctrine\DBAL\Connection;

/**
 * The same seed in development, CI and tests.
 *
 * Seeding is part of the reset, not of a migration: content can change
 * without a schema migration.
 */
final class Fixtures
{
    public static function seed(Connection $connection): void
    {
        $pages = [
            [
                'id' => 'page-home',
                'path' => '',
                'title' => 'Field notes',
                'body' => '<p>This home page is not a controller: it is a row in PostgreSQL, resolved by <code>Pages\PageResolver</code>.</p><p><a href="/field-notes/hello">Read the first field note</a>.</p>',
            ],
            [
                'id' => 'page-about',
                'path' => 'about',
                'title' => 'About this witness',
                'body' => '<p>Two modules share one application: <strong>Pages</strong> resolves dynamic content, <strong>Docs</strong> declares its routes in <code>routes.php</code> and claims <code>/help</code>.</p>',
            ],
            [
                'id' => 'page-hello',
                'path' => 'field-notes/hello',
                'title' => 'Hello, Kaly',
                'body' => '<p>The resolver only decided that this url exists. The link that brought you here was produced by the application service <code>PageUrlGenerator</code>.</p>',
            ],
            [
                'id' => 'page-cafe',
                'path' => 'field-notes/café',
                'title' => 'A page with an accent',
                'body' => '<p>Encoded path segments survive the round trip from generation to resolution.</p>',
            ],
        ];

        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s.uP');

        foreach ($pages as $page) {
            $connection->insert('pages', [
                ...$page,
                'updated_at' => $now,
            ]);
        }
    }

    public static function truncate(Connection $connection): void
    {
        $connection->executeStatement(
            'TRUNCATE TABLE kaly_tasks, contact_messages, pages RESTART IDENTITY CASCADE',
        );
    }
}
