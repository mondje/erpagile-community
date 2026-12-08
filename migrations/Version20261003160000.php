<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Journal d'audit.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261003160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Journal d\'audit (audit_log).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE audit_log (id UUID NOT NULL, occurred_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, action VARCHAR(30) NOT NULL, entity_type VARCHAR(80) DEFAULT NULL, entity_id VARCHAR(64) DEFAULT NULL, entity_label VARCHAR(255) DEFAULT NULL, changes JSON DEFAULT NULL, user_id VARCHAR(64) DEFAULT NULL, user_label VARCHAR(255) DEFAULT NULL, company_id VARCHAR(64) DEFAULT NULL, ip_address VARCHAR(45) DEFAULT NULL, route VARCHAR(255) DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_audit_occurred ON audit_log (occurred_at)');
        $this->addSql('CREATE INDEX idx_audit_entity ON audit_log (entity_type, entity_id)');
        $this->addSql('CREATE INDEX idx_audit_company ON audit_log (company_id)');
        $this->addSql('CREATE INDEX idx_audit_user ON audit_log (user_id)');
        $this->addSql("COMMENT ON COLUMN audit_log.id IS '(DC2Type:uuid)'");
        $this->addSql("COMMENT ON COLUMN audit_log.occurred_at IS '(DC2Type:datetime_immutable)'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE audit_log');
    }
}
