<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Taux de change : cours par devise et par date, cours appliqué à chaque
 * facture et montants portés au compte du tiers en devise de la société.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261004090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Taux de change et montants des factures en devise de la société.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE acc_exchange_rates (id UUID NOT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, currency VARCHAR(3) NOT NULL, rate_date DATE DEFAULT NULL, rate NUMERIC(18, 8) NOT NULL, source VARCHAR(100) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_E3D3D1FDE12AB56 ON acc_exchange_rates (created_by)');
        $this->addSql('CREATE INDEX IDX_E3D3D1F16FE72E1 ON acc_exchange_rates (updated_by)');
        $this->addSql('CREATE INDEX IDX_E3D3D1F979B1AD6 ON acc_exchange_rates (company_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_acc_rate_currency_date_company ON acc_exchange_rates (currency, rate_date, company_id)');
        $this->addSql('COMMENT ON COLUMN acc_exchange_rates.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_exchange_rates.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_exchange_rates.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_exchange_rates.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_exchange_rates.rate IS \'(DC2Type:numeric_float)\'');
        $this->addSql('ALTER TABLE acc_exchange_rates ADD CONSTRAINT FK_E3D3D1FDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_exchange_rates ADD CONSTRAINT FK_E3D3D1F16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_exchange_rates ADD CONSTRAINT FK_E3D3D1F979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_invoices ADD exchange_rate NUMERIC(18, 8) DEFAULT NULL');
        $this->addSql('ALTER TABLE acc_invoices ADD company_total NUMERIC(15, 2) DEFAULT NULL');
        $this->addSql('ALTER TABLE acc_invoices ADD company_paid NUMERIC(15, 2) DEFAULT \'0\' NOT NULL');
        $this->addSql('COMMENT ON COLUMN acc_invoices.exchange_rate IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoices.company_total IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoices.company_paid IS \'(DC2Type:numeric_float)\'');
        // Factures déjà comptabilisées : tenues dans la devise de la société.
        $this->addSql("UPDATE acc_invoices SET exchange_rate = 1, company_total = total, company_paid = amount_paid WHERE status IN ('posted', 'paid')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE acc_invoices DROP exchange_rate');
        $this->addSql('ALTER TABLE acc_invoices DROP company_total');
        $this->addSql('ALTER TABLE acc_invoices DROP company_paid');
        $this->addSql('DROP TABLE acc_exchange_rates');
    }
}
