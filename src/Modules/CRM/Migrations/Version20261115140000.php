<?php

declare(strict_types=1);

namespace App\Modules\CRM\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * CRM 1.4.0 : accès au portail client et jetons de connexion.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261115140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'CRM 1.4.0 : accès au portail client et jetons de connexion.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE crm_portal_accesses (id UUID NOT NULL, customer_id UUID NOT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, email VARCHAR(180) NOT NULL, name VARCHAR(150) DEFAULT NULL, enabled BOOLEAN NOT NULL, invited_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, last_login_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_A80BD56E9395C3F3 ON crm_portal_accesses (customer_id)');
        $this->addSql('CREATE INDEX IDX_A80BD56EDE12AB56 ON crm_portal_accesses (created_by)');
        $this->addSql('CREATE INDEX IDX_A80BD56E16FE72E1 ON crm_portal_accesses (updated_by)');
        $this->addSql('CREATE INDEX IDX_A80BD56E979B1AD6 ON crm_portal_accesses (company_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_crm_portal_email ON crm_portal_accesses (company_id, email)');
        $this->addSql('COMMENT ON COLUMN crm_portal_accesses.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_portal_accesses.customer_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_portal_accesses.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_portal_accesses.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_portal_accesses.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_portal_accesses.invited_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN crm_portal_accesses.last_login_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE crm_portal_tokens (id UUID NOT NULL, access_id UUID NOT NULL, kind VARCHAR(10) NOT NULL, token_hash VARCHAR(64) NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, used_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_C57E6B84B3BC57DA ON crm_portal_tokens (token_hash)');
        $this->addSql('CREATE INDEX IDX_C57E6B844FEA67CF ON crm_portal_tokens (access_id)');
        $this->addSql('CREATE INDEX idx_crm_portal_token_expiry ON crm_portal_tokens (expires_at)');
        $this->addSql('COMMENT ON COLUMN crm_portal_tokens.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_portal_tokens.access_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_portal_tokens.expires_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN crm_portal_tokens.used_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN crm_portal_tokens.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('ALTER TABLE crm_portal_accesses ADD CONSTRAINT FK_A80BD56E9395C3F3 FOREIGN KEY (customer_id) REFERENCES crm_customers (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_portal_accesses ADD CONSTRAINT FK_A80BD56EDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_portal_accesses ADD CONSTRAINT FK_A80BD56E16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_portal_accesses ADD CONSTRAINT FK_A80BD56E979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_portal_tokens ADD CONSTRAINT FK_C57E6B844FEA67CF FOREIGN KEY (access_id) REFERENCES crm_portal_accesses (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE crm_portal_tokens');
        $this->addSql('DROP TABLE crm_portal_accesses');
    }
}
