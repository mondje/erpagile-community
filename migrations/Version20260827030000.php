<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add module_versions table.
 */
final class Version20260827030000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add module_versions table';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(<<<'SQL'
            CREATE TABLE module_versions (
                id UUID NOT NULL,
                module_id UUID NOT NULL,
                version VARCHAR(50) NOT NULL,
                changelog TEXT DEFAULT NULL,
                download_url VARCHAR(255) NOT NULL,
                checksum VARCHAR(64) NOT NULL,
                dependencies JSON DEFAULT NULL,
                created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_7D1C932CAFC2B591 ON module_versions (module_id)');
        $this->addSql('ALTER TABLE module_versions ADD CONSTRAINT FK_7D1C932CAFC2B591 FOREIGN KEY (module_id) REFERENCES modules (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE module_versions');
    }
}
