<?php

declare(strict_types=1);

use App\Tests\Witness;

use function Kaly\Tests\expect;
use function Kaly\Tests\test;

return [
    test('the migration creates the application and queue tables', function (Witness $witness): void {
        $tables = array_map(
            static fn(Doctrine\DBAL\Schema\Table $table): string => $table->getObjectName()->getUnqualifiedName()->getValue(),
            $witness->connection->createSchemaManager()->introspectTables(),
        );

        expect($tables)->toContain('pages');
        expect($tables)->toContain('contact_messages');
        expect($tables)->toContain('kaly_tasks');
        expect($tables)->toContain('doctrine_migration_versions');
    }),

    test('the seed is reproducible and reset between tests', function (Witness $witness): void {
        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM pages'))->toBe(4);
        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM contact_messages'))->toBe(0);
        expect((int) $witness->connection->fetchOne('SELECT COUNT(*) FROM kaly_tasks'))->toBe(0);
        expect((int) $witness->connection->fetchOne(
            "SELECT COUNT(*) FROM pages WHERE path = 'field-notes/café'",
        ))->toBe(1);
    }),
];
