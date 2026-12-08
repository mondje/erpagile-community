<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Règlement : montant dans la devise de la société (tableaux de bord
 * multidevises). Les règlements existants reprennent le cours de leur facture.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261004130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'acc_payments : montant en devise de la société.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE acc_payments ADD company_amount NUMERIC(15, 2) DEFAULT NULL');
        $this->addSql('COMMENT ON COLUMN acc_payments.company_amount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('UPDATE acc_payments p SET company_amount = ROUND(p.amount * COALESCE(i.exchange_rate, 1), 2) FROM acc_invoices i WHERE i.id = p.invoice_id AND p.entry_id IS NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE acc_payments DROP company_amount');
    }
}
