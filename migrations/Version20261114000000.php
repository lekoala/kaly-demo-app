<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Kaly\Tasks\Connection\DoctrineConnection;
use Kaly\Tasks\Store\PostgresTaskStore;

/**
 * The demo schema: CMS pages, contact messages and the kaly-tasks queue.
 *
 * The queue DDL comes from PostgresTaskStore::schema(), so the migration
 * cannot drift from the engine's own definition.
 */
final class Version20261114000000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Create pages, contact_messages and the kaly_tasks queue';
    }

    /**
     * @throws \Doctrine\DBAL\Exception
     */
    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE pages (
                id TEXT PRIMARY KEY,
                path TEXT NOT NULL UNIQUE,
                title TEXT NOT NULL,
                body TEXT NOT NULL,
                updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE contact_messages (
                id TEXT PRIMARY KEY,
                name TEXT NOT NULL,
                email TEXT NOT NULL,
                message TEXT NOT NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT now()
            )
            SQL);

        $store = new PostgresTaskStore(new DoctrineConnection($this->connection));
        foreach ($store->schema() as $statement) {
            $this->addSql($statement);
        }
    }

    /**
     * @throws \Doctrine\DBAL\Exception
     */
    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS kaly_tasks');
        $this->addSql('DROP TABLE IF EXISTS contact_messages');
        $this->addSql('DROP TABLE IF EXISTS pages');
    }
}
