<?php

declare(strict_types=1);

namespace App\Modules\CRM\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add company_id to crm_activities table.
 */
final class Version20260825040000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add company_id to crm_activities table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crm_activities ADD company_id UUID DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_crm_activities_company_id ON crm_activities (company_id)');
        $this->addSql('ALTER TABLE crm_activities ADD CONSTRAINT fk_crm_activities_company FOREIGN KEY (company_id) REFERENCES companies (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crm_activities DROP CONSTRAINT fk_crm_activities_company');
        $this->addSql('DROP INDEX idx_crm_activities_company_id');
        $this->addSql('ALTER TABLE crm_activities DROP company_id');
    }
}
