<?php

declare(strict_types=1);

namespace App\Modules\CRM\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add created_at and updated_at columns to crm_status_histories table.
 */
final class Version20260825060000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add created_at and updated_at columns to crm_status_histories table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crm_status_histories ADD created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL');
        $this->addSql('ALTER TABLE crm_status_histories ADD updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL');
        // Set default values for existing rows (use changed_at as fallback or now)
        $this->addSql('UPDATE crm_status_histories SET created_at = changed_at, updated_at = changed_at');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crm_status_histories DROP created_at');
        $this->addSql('ALTER TABLE crm_status_histories DROP updated_at');
    }
}
