<?php

declare(strict_types=1);

namespace App\Modules\CRM\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Rename crm_status_history table to crm_status_histories.
 */
final class Version20260825050000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rename crm_status_history table to crm_status_histories';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crm_status_history RENAME TO crm_status_histories');
        $this->addSql('ALTER INDEX idx_crm_status_history_opportunity_id RENAME TO idx_crm_status_histories_opportunity_id');
        $this->addSql('ALTER INDEX idx_crm_status_history_changed_by RENAME TO idx_crm_status_histories_changed_by');
        // Note: uniq_crm_opportunities_title is on crm_opportunities table, not affected
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crm_status_histories RENAME TO crm_status_history');
        $this->addSql('ALTER INDEX idx_crm_status_histories_opportunity_id RENAME TO idx_crm_status_history_opportunity_id');
        $this->addSql('ALTER INDEX idx_crm_status_histories_changed_by RENAME TO idx_crm_status_history_changed_by');
    }
}
