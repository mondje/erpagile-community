<?php

declare(strict_types=1);

namespace App\Modules\CRM\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add customer_interactions table for CRM module.
 */
final class Version20260825000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add customer_interactions table for CRM module';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE crm_customer_interactions (id UUID NOT NULL, type VARCHAR(20) NOT NULL, title VARCHAR(255) NOT NULL, description TEXT DEFAULT NULL, interaction_date TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, duration VARCHAR(255) DEFAULT NULL, customer_id UUID NOT NULL, contact_id UUID DEFAULT NULL, opportunity_id UUID DEFAULT NULL, lead_id UUID DEFAULT NULL, assigned_to_id UUID DEFAULT NULL, outcome VARCHAR(50) DEFAULT NULL, company_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_crm_customer_interactions_company_id ON crm_customer_interactions (company_id)');
        $this->addSql('CREATE INDEX idx_crm_customer_interactions_contact_id ON crm_customer_interactions (contact_id)');
        $this->addSql('CREATE INDEX idx_crm_customer_interactions_customer_id ON crm_customer_interactions (customer_id)');
        $this->addSql('CREATE INDEX idx_crm_customer_interactions_lead_id ON crm_customer_interactions (lead_id)');
        $this->addSql('CREATE INDEX idx_crm_customer_interactions_opportunity_id ON crm_customer_interactions (opportunity_id)');
        $this->addSql('CREATE INDEX idx_crm_customer_interactions_assigned_to_id ON crm_customer_interactions (assigned_to_id)');
        $this->addSql('CREATE INDEX idx_crm_customer_interactions_created_by ON crm_customer_interactions (created_by)');
        $this->addSql('CREATE INDEX idx_crm_customer_interactions_updated_by ON crm_customer_interactions (updated_by)');
        $this->addSql('ALTER TABLE crm_customer_interactions ADD CONSTRAINT fk_crm_customer_interactions_contact FOREIGN KEY (contact_id) REFERENCES crm_contacts (id)');
        $this->addSql('ALTER TABLE crm_customer_interactions ADD CONSTRAINT fk_crm_customer_interactions_customer FOREIGN KEY (customer_id) REFERENCES crm_customers (id)');
        $this->addSql('ALTER TABLE crm_customer_interactions ADD CONSTRAINT fk_crm_customer_interactions_lead FOREIGN KEY (lead_id) REFERENCES crm_leads (id)');
        $this->addSql('ALTER TABLE crm_customer_interactions ADD CONSTRAINT fk_crm_customer_interactions_opportunity FOREIGN KEY (opportunity_id) REFERENCES crm_opportunities (id)');
        $this->addSql('ALTER TABLE crm_customer_interactions ADD CONSTRAINT fk_crm_customer_interactions_company FOREIGN KEY (company_id) REFERENCES companies (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE crm_customer_interactions');
    }
}
