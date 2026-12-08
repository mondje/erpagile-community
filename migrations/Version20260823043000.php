<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add ModuleApp entity.
 */
final class Version20260823043000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add ModuleApp entity';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE module_apps (id UUID NOT NULL, code VARCHAR(50) NOT NULL, label VARCHAR(150) NOT NULL, icon VARCHAR(100) DEFAULT NULL, route VARCHAR(250) DEFAULT NULL, position INT DEFAULT NULL, required_permission VARCHAR(150) DEFAULT NULL, required_access_level VARCHAR(20) DEFAULT NULL, enabled BOOLEAN NOT NULL, module_id UUID NOT NULL, PRIMARY KEY(id))');
        $this->addSql('ALTER TABLE module_apps ADD CONSTRAINT UNIQ_MODULE_APP_CODE UNIQUE (module_id, code)');
        $this->addSql('CREATE INDEX IDX_MODULE_APP_MODULE_ID ON module_apps (module_id)');
        $this->addSql('ALTER TABLE module_apps ADD CONSTRAINT FK_MODULE_APP_MODULE_ID FOREIGN KEY (module_id) REFERENCES modules (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE module_apps DROP FOREIGN KEY FK_MODULE_APP_MODULE_ID');
        $this->addSql('DROP TABLE module_apps');
    }
}
