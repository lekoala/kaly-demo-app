<?php

declare(strict_types=1);

namespace App\Tests;

final class SchemaTest extends IntegrationTestCase
{
    public function testTheMigrationCreatesTheApplicationAndQueueTables(): void
    {
        $tables = $this->connection()->createSchemaManager()->listTableNames();

        $this->assertContains('pages', $tables);
        $this->assertContains('contact_messages', $tables);
        $this->assertContains('kaly_tasks', $tables);
        $this->assertContains('doctrine_migration_versions', $tables);
    }

    public function testTheSeedIsReproducibleAndResetBetweenTests(): void
    {
        $this->assertSame(4, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM pages'));
        $this->assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM contact_messages'));
        $this->assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM kaly_tasks'));
        $this->assertSame(1, (int) $this->connection()->fetchOne(
            "SELECT COUNT(*) FROM pages WHERE path = 'field-notes/café'",
        ));
    }
}
