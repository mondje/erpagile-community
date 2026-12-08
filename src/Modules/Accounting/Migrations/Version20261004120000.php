<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Facture : dernier envoi par email (date, destinataire).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261004120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'acc_invoices : envoi par email.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE acc_invoices ADD sent_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE acc_invoices ADD sent_to VARCHAR(180) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE acc_invoices DROP sent_at');
        $this->addSql('ALTER TABLE acc_invoices DROP sent_to');
    }
}
