<?php

declare(strict_types=1);

namespace App\Modules\CRM\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add company_id to crm_status_histories table.
 */
final class Version20260828010000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add company_id to crm_status_histories table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crm_status_histories ADD company_id UUID DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_crm_status_histories_company_id ON crm_status_histories (company_id)');
        $this->addSql('ALTER TABLE crm_status_histories ADD CONSTRAINT fk_crm_status_histories_company FOREIGN KEY (company_id) REFERENCES companies (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crm_status_histories DROP CONSTRAINT fk_crm_status_histories_company');
        $this->addSql('DROP INDEX idx_crm_status_histories_company_id');
        $this->addSql('ALTER TABLE crm_status_histories DROP company_id');
    }
}
