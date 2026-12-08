<?php

declare(strict_types=1);

namespace App\Modules\CRM\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add missing created_by and updated_by columns to crm_status_histories table.
 */
final class Version20260828000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add missing created_by and updated_by columns to crm_status_histories table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crm_status_histories ADD created_by UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE crm_status_histories ADD updated_by UUID DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_crm_status_histories_created_by ON crm_status_histories (created_by)');
        $this->addSql('CREATE INDEX idx_crm_status_histories_updated_by ON crm_status_histories (updated_by)');
        $this->addSql('ALTER TABLE crm_status_histories ADD CONSTRAINT fk_crm_status_histories_created_by FOREIGN KEY (created_by) REFERENCES users (id)');
        $this->addSql('ALTER TABLE crm_status_histories ADD CONSTRAINT fk_crm_status_histories_updated_by FOREIGN KEY (updated_by) REFERENCES users (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crm_status_histories DROP CONSTRAINT fk_crm_status_histories_updated_by');
        $this->addSql('ALTER TABLE crm_status_histories DROP CONSTRAINT fk_crm_status_histories_created_by');
        $this->addSql('DROP INDEX idx_crm_status_histories_updated_by');
        $this->addSql('DROP INDEX idx_crm_status_histories_created_by');
        $this->addSql('ALTER TABLE crm_status_histories DROP updated_by');
        $this->addSql('ALTER TABLE crm_status_histories DROP created_by');
    }
}
