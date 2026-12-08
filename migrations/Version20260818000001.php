<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Change enabled column type from smallint to boolean in menus table.
 */
final class Version20260818000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Change enabled column type from smallint to boolean in menus table';
    }

    public function up(Schema $schema): void
    {
        // Since table is empty, we can simply drop and recreate the column
        $this->addSql('ALTER TABLE menus DROP COLUMN enabled');
        $this->addSql('ALTER TABLE menus ADD COLUMN enabled BOOLEAN NOT NULL DEFAULT TRUE');
    }

    public function down(Schema $schema): void
    {
        // Reverse: drop boolean and recreate smallint
        $this->addSql('ALTER TABLE menus DROP COLUMN enabled');
        $this->addSql('ALTER TABLE menus ADD COLUMN enabled SMALLINT NOT NULL DEFAULT 1');
    }
}
