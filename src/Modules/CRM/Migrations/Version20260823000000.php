<?php

declare(strict_types=1);

namespace App\Modules\CRM\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add leads table for CRM module.
 */
final class Version20260823000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add leads table for CRM module';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE crm_leads (id UUID NOT NULL, first_name VARCHAR(255) NOT NULL, last_name VARCHAR(255) NOT NULL, email VARCHAR(255) NOT NULL, phone VARCHAR(20) DEFAULT NULL, phone2 VARCHAR(20) DEFAULT NULL, job_title VARCHAR(255) DEFAULT NULL, website VARCHAR(255) DEFAULT NULL, description TEXT DEFAULT NULL, status VARCHAR(50) NOT NULL, source VARCHAR(255) DEFAULT NULL, estimated_value DECIMAL(10,2) DEFAULT NULL, expected_close_date DATE DEFAULT NULL, score INT DEFAULT NULL, contact_id UUID DEFAULT NULL, customer_id UUID DEFAULT NULL, company_id UUID NOT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_crm_leads_email ON crm_leads (email)');
        $this->addSql('CREATE UNIQUE INDEX uniq_crm_leads_phone ON crm_leads (phone) WHERE phone IS NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_crm_leads_phone2 ON crm_leads (phone2) WHERE phone2 IS NOT NULL');
        $this->addSql('CREATE INDEX idx_crm_leads_contact_id ON crm_leads (contact_id)');
        $this->addSql('CREATE INDEX idx_crm_leads_customer_id ON crm_leads (customer_id)');
        $this->addSql('CREATE INDEX idx_crm_leads_company_id ON crm_leads (company_id)');
        $this->addSql('CREATE INDEX idx_crm_leads_created_by ON crm_leads (created_by)');
        $this->addSql('CREATE INDEX idx_crm_leads_updated_by ON crm_leads (updated_by)');
        $this->addSql('CREATE INDEX idx_crm_leads_score ON crm_leads (score)');
        $this->addSql('CREATE INDEX idx_crm_leads_status ON crm_leads (status)');
        $this->addSql('ALTER TABLE crm_leads ADD CONSTRAINT fk_crm_leads_company FOREIGN KEY (company_id) REFERENCES companies (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE crm_leads');
    }
}
