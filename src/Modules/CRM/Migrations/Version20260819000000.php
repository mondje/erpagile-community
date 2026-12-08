<?php

declare(strict_types=1);

namespace App\Modules\CRM\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Initial CRM module schema.
 */
final class Version20260819000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create initial CRM module tables';
    }

    public function up(Schema $schema): void
    {
        // Create tables first
        $this->addSql('CREATE TABLE crm_activity_types (id UUID NOT NULL, name VARCHAR(100) NOT NULL, color VARCHAR(20) NOT NULL, icon VARCHAR(50) NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_crm_activity_types_name ON crm_activity_types (name)');
        $this->addSql('CREATE TABLE crm_contacts (id UUID NOT NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, email VARCHAR(180) NOT NULL, phone VARCHAR(20) DEFAULT NULL, position VARCHAR(100) DEFAULT NULL, customer_id UUID NOT NULL, company_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_crm_contacts_company_id ON crm_contacts (company_id)');
        $this->addSql('CREATE INDEX idx_crm_contacts_created_by ON crm_contacts (created_by)');
        $this->addSql('CREATE INDEX idx_crm_contacts_customer_id ON crm_contacts (customer_id)');
        $this->addSql('CREATE INDEX idx_crm_contacts_updated_by ON crm_contacts (updated_by)');
        $this->addSql('CREATE TABLE crm_customers (id UUID NOT NULL, name VARCHAR(255) NOT NULL, type VARCHAR(50) NOT NULL, email VARCHAR(180) DEFAULT NULL, phone VARCHAR(20) DEFAULT NULL, phone2 VARCHAR(20) DEFAULT NULL, address TEXT DEFAULT NULL, address2 TEXT DEFAULT NULL, website VARCHAR(255) DEFAULT NULL, logo VARCHAR(255) DEFAULT NULL, company_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_crm_customers_company_id ON crm_customers (company_id)');
        $this->addSql('CREATE INDEX idx_crm_customers_created_by ON crm_customers (created_by)');
        $this->addSql('CREATE INDEX idx_crm_customers_updated_by ON crm_customers (updated_by)');
        $this->addSql('CREATE TABLE crm_activities (id UUID NOT NULL, title VARCHAR(255) NOT NULL, description TEXT NOT NULL, due_date TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, completed BOOLEAN NOT NULL, activity_type_id UUID DEFAULT NULL, opportunity_id UUID DEFAULT NULL, assigned_to_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_crm_activities_activity_type_id ON crm_activities (activity_type_id)');
        $this->addSql('CREATE INDEX idx_crm_activities_opportunity_id ON crm_activities (opportunity_id)');
        $this->addSql('CREATE INDEX idx_crm_activities_assigned_to_id ON crm_activities (assigned_to_id)');
        $this->addSql('CREATE INDEX idx_crm_activities_created_by ON crm_activities (created_by)');
        $this->addSql('CREATE INDEX idx_crm_activities_updated_by ON crm_activities (updated_by)');
        $this->addSql('CREATE TABLE crm_opportunities (id UUID NOT NULL, title VARCHAR(255) NOT NULL, description TEXT NOT NULL, estimated_value DECIMAL(10,2) NOT NULL, status VARCHAR(50) NOT NULL, stage VARCHAR(50) NOT NULL, contact_id UUID NOT NULL, customer_id UUID NOT NULL, assigned_to_id UUID DEFAULT NULL, closed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, company_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_crm_opportunities_contact_id ON crm_opportunities (contact_id)');
        $this->addSql('CREATE INDEX idx_crm_opportunities_customer_id ON crm_opportunities (customer_id)');
        $this->addSql('CREATE INDEX idx_crm_opportunities_assigned_to_id ON crm_opportunities (assigned_to_id)');
        $this->addSql('CREATE INDEX idx_crm_opportunities_company_id ON crm_opportunities (company_id)');
        $this->addSql('CREATE INDEX idx_crm_opportunities_created_by ON crm_opportunities (created_by)');
        $this->addSql('CREATE INDEX idx_crm_opportunities_updated_by ON crm_opportunities (updated_by)');
        $this->addSql('CREATE UNIQUE INDEX uniq_crm_opportunities_title ON crm_opportunities (title)');
        $this->addSql('CREATE TABLE crm_status_history (id UUID NOT NULL, opportunity_id UUID NOT NULL, status VARCHAR(50) NOT NULL, changed_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, changed_by UUID DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_crm_status_history_opportunity_id ON crm_status_history (opportunity_id)');
        $this->addSql('CREATE INDEX idx_crm_status_history_changed_by ON crm_status_history (changed_by)');

        // Now add foreign key constraints after tables exist
        $this->addSql('ALTER TABLE crm_contacts ADD CONSTRAINT fk_crm_contacts_customer FOREIGN KEY (customer_id) REFERENCES crm_customers (id)');
        $this->addSql('ALTER TABLE crm_contacts ADD CONSTRAINT fk_crm_contacts_company FOREIGN KEY (company_id) REFERENCES companies (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE crm_status_history');
        $this->addSql('DROP TABLE crm_opportunities');
        $this->addSql('DROP TABLE crm_activities');
        $this->addSql('DROP TABLE crm_customers');
        $this->addSql('DROP TABLE crm_contacts');
        $this->addSql('DROP TABLE crm_activity_types');
    }
}
