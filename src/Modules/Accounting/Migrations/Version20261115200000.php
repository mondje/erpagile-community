<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Comptabilité 1.6.1 : certification électronique des factures (réglages, état de certification des factures).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261115200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Comptabilité 1.6.1 : certification électronique des factures (réglages, état de certification des factures).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE acc_einvoice_settings (id UUID NOT NULL, company_id UUID DEFAULT NULL, provider VARCHAR(20) NOT NULL, enabled BOOLEAN NOT NULL, api_url VARCHAR(255) DEFAULT NULL, api_key VARCHAR(1000) DEFAULT NULL, point_of_sale VARCHAR(100) DEFAULT NULL, establishment VARCHAR(100) DEFAULT NULL, default_template VARCHAR(10) NOT NULL, exempt_code VARCHAR(10) DEFAULT NULL, auto_certify BOOLEAN NOT NULL, commercial_message VARCHAR(255) DEFAULT NULL, footer VARCHAR(255) DEFAULT NULL, sticker_balance INT DEFAULT NULL, last_warning VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_acc_einvoice_company ON acc_einvoice_settings (company_id)');
        $this->addSql('COMMENT ON COLUMN acc_einvoice_settings.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_einvoice_settings.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('ALTER TABLE acc_einvoice_settings ADD CONSTRAINT FK_64C0D24979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_invoices ADD certification_status VARCHAR(20) DEFAULT \'none\' NOT NULL');
        $this->addSql('ALTER TABLE acc_invoices ADD certification_reference VARCHAR(60) DEFAULT NULL');
        $this->addSql('ALTER TABLE acc_invoices ADD certification_token VARCHAR(500) DEFAULT NULL');
        $this->addSql('ALTER TABLE acc_invoices ADD certification_external_id VARCHAR(80) DEFAULT NULL');
        $this->addSql('ALTER TABLE acc_invoices ADD certification_items JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE acc_invoices ADD certified_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE acc_invoices ADD certification_error VARCHAR(500) DEFAULT NULL');
        $this->addSql('COMMENT ON COLUMN acc_invoices.certified_at IS \'(DC2Type:datetime_immutable)\'');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE acc_einvoice_settings');
        $this->addSql('ALTER TABLE acc_invoices DROP certification_status');
        $this->addSql('ALTER TABLE acc_invoices DROP certification_reference');
        $this->addSql('ALTER TABLE acc_invoices DROP certification_token');
        $this->addSql('ALTER TABLE acc_invoices DROP certification_external_id');
        $this->addSql('ALTER TABLE acc_invoices DROP certification_items');
        $this->addSql('ALTER TABLE acc_invoices DROP certified_at');
        $this->addSql('ALTER TABLE acc_invoices DROP certification_error');
    }
}
