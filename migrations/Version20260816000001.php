<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Adding missing columns to modules table and fixing installed default.
 */
final class Version20260816000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add missing columns to modules table: description, price, currency, authorLogo, premium and fix installed default from true to false';
    }

    public function up(Schema $schema): void
    {
        // Add missing columns that don't exist yet
        $this->addSql('ALTER TABLE modules ADD COLUMN description VARCHAR(250) DEFAULT NULL');
        $this->addSql('ALTER TABLE modules ADD COLUMN price DECIMAL(10,2) DEFAULT NULL');
        $this->addSql('ALTER TABLE modules ADD COLUMN currency VARCHAR(3) DEFAULT NULL');
        $this->addSql('ALTER TABLE modules ADD COLUMN author_logo VARCHAR(250) DEFAULT NULL');
        $this->addSql('ALTER TABLE modules ADD COLUMN premium BOOLEAN NOT NULL DEFAULT FALSE');

        // Fix the installed column default (was true, should be false to match entity)
        $this->addSql('ALTER TABLE modules ALTER COLUMN installed SET DEFAULT FALSE');
    }

    public function down(Schema $schema): void
    {
        // Revert the installed column default
        $this->addSql('ALTER TABLE modules ALTER COLUMN installed SET DEFAULT TRUE');

        // Drop the added columns
        $this->addSql('ALTER TABLE modules DROP COLUMN description');
        $this->addSql('ALTER TABLE modules DROP COLUMN price');
        $this->addSql('ALTER TABLE modules DROP COLUMN currency');
        $this->addSql('ALTER TABLE modules DROP COLUMN author_logo');
        $this->addSql('ALTER TABLE modules DROP COLUMN premium');
    }
}
