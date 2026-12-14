<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202000000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Add the optional phone number used by SMS acknowledgements';
    }

    /**
     * @throws \Doctrine\DBAL\Exception
     */
    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE contact_messages ADD COLUMN phone TEXT NULL');
    }

    /**
     * @throws \Doctrine\DBAL\Exception
     */
    #[\Override]
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE contact_messages DROP COLUMN phone');
    }
}
