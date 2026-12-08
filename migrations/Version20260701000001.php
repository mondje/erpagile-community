<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Creating the menus table.
 *
 *  Each menu belongs to a module and can have a parent (self-join)
 *  to build the navigation tree with arbitrary depth.
 */
final class Version20260701000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create menus table — module navigation tree with ACL';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<SQL
            CREATE TABLE menus (
                id UUID NOT NULL,
                module_id UUID NOT NULL,
                parent_id UUID DEFAULT NULL,

                code VARCHAR(150) NOT NULL,
                label VARCHAR(150) NOT NULL,
                icon VARCHAR(60) DEFAULT NULL,
                route VARCHAR(200) DEFAULT NULL,
                type VARCHAR(20) NOT NULL,
                position INT NOT NULL DEFAULT 0,

                required_permission VARCHAR(150) DEFAULT NULL,
                required_access_level VARCHAR(20) DEFAULT NULL,

                enabled SMALLINT NOT NULL DEFAULT 1,

                created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,

                PRIMARY KEY (id)
            )
        SQL);

        // Referential integrity constraints
        $this->addSql(<<<SQL
            ALTER TABLE menus
                ADD CONSTRAINT FK_menus_module
                    FOREIGN KEY (module_id) REFERENCES modules (id) ON DELETE CASCADE,
                ADD CONSTRAINT FK_menus_parent
                    FOREIGN KEY (parent_id) REFERENCES menus (id) ON DELETE CASCADE
        SQL);

        // Index for frequently requests
        $this->addSql('CREATE UNIQUE INDEX UNIQ_menus_code ON menus (code)');
        $this->addSql('CREATE INDEX IDX_menus_module_position ON menus (module_id, position)');
        $this->addSql('CREATE INDEX IDX_menus_parent ON menus (parent_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE menus DROP FOREIGN KEY FK_menus_module');
        $this->addSql('ALTER TABLE menus DROP FOREIGN KEY FK_menus_parent');
        $this->addSql('DROP TABLE menus');
    }
}
