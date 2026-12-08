<?php

declare(strict_types=1);

namespace App\Modules\CRM\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Add probability column to opportunities table.
 */
final class Version20260824000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add probability column to opportunities table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crm_opportunities ADD probability SMALLINT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crm_opportunities DROP probability');
    }
}
