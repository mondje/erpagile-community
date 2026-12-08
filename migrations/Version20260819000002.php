<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Create module_views table.
 */
final class Version20260819000002 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create module_views table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<SQL
            CREATE TABLE module_views (
                id UUID NOT NULL,
                module_id UUID NOT NULL,
                view_type VARCHAR(20) NOT NULL,
                title VARCHAR(150) NOT NULL,
                endpoint VARCHAR(200) NOT NULL,
                view_schema JSON NOT NULL,
                filters JSON NOT NULL,
                actions JSON NOT NULL,
                default_sort JSON DEFAULT NULL,
                required_permission VARCHAR(150) DEFAULT NULL,
                enabled BOOLEAN NOT NULL DEFAULT TRUE,
                created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                PRIMARY KEY (id)
            )
SQL);

        $this->addSql('ALTER TABLE module_views ADD CONSTRAINT FK_module_views_module FOREIGN KEY (module_id) REFERENCES modules (id) ON DELETE CASCADE');
        $this->addSql('CREATE INDEX IDX_module_views_module_id ON module_views (module_id)');
        $this->addSql('CREATE INDEX IDX_module_views_enabled ON module_views (enabled)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE module_views');
    }
}
