<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Relances des factures impayées : nombre et date de la dernière.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261031130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Relances des factures impayées.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE acc_invoices ADD reminder_count INT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE acc_invoices ADD last_reminder_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE acc_invoices DROP reminder_count');
        $this->addSql('ALTER TABLE acc_invoices DROP last_reminder_at');
    }
}
