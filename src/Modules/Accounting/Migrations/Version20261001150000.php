<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Schéma du module Comptabilité : plan comptable, journaux, taxes, factures, règlements, écritures.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261001150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Schéma du module Comptabilité : plan comptable, journaux, taxes, factures, règlements, écritures.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE acc_journal_entry_lines (id UUID NOT NULL, entry_id UUID DEFAULT NULL, account_id UUID DEFAULT NULL, label VARCHAR(255) DEFAULT NULL, partner VARCHAR(200) DEFAULT NULL, debit NUMERIC(15, 2) NOT NULL, credit NUMERIC(15, 2) NOT NULL, position INT NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_2F97C49CBA364942 ON acc_journal_entry_lines (entry_id)');
        $this->addSql('CREATE INDEX IDX_2F97C49C9B6B5FBA ON acc_journal_entry_lines (account_id)');
        $this->addSql('COMMENT ON COLUMN acc_journal_entry_lines.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_journal_entry_lines.entry_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_journal_entry_lines.account_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_journal_entry_lines.debit IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_journal_entry_lines.credit IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE acc_payments (id UUID NOT NULL, invoice_id UUID DEFAULT NULL, journal_id UUID DEFAULT NULL, entry_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, payment_date DATE DEFAULT NULL, amount NUMERIC(15, 2) NOT NULL, method VARCHAR(30) NOT NULL, reference VARCHAR(100) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_96DF63BE2989F1FD ON acc_payments (invoice_id)');
        $this->addSql('CREATE INDEX IDX_96DF63BE478E8802 ON acc_payments (journal_id)');
        $this->addSql('CREATE INDEX IDX_96DF63BEBA364942 ON acc_payments (entry_id)');
        $this->addSql('CREATE INDEX IDX_96DF63BEDE12AB56 ON acc_payments (created_by)');
        $this->addSql('CREATE INDEX IDX_96DF63BE16FE72E1 ON acc_payments (updated_by)');
        $this->addSql('CREATE INDEX IDX_96DF63BE979B1AD6 ON acc_payments (company_id)');
        $this->addSql('COMMENT ON COLUMN acc_payments.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_payments.invoice_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_payments.journal_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_payments.entry_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_payments.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_payments.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_payments.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_payments.amount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE acc_journals (id UUID NOT NULL, default_account_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, code VARCHAR(10) NOT NULL, name VARCHAR(150) NOT NULL, type VARCHAR(30) NOT NULL, active BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_E0AFAD4DD3480BD9 ON acc_journals (default_account_id)');
        $this->addSql('CREATE INDEX IDX_E0AFAD4DDE12AB56 ON acc_journals (created_by)');
        $this->addSql('CREATE INDEX IDX_E0AFAD4D16FE72E1 ON acc_journals (updated_by)');
        $this->addSql('CREATE INDEX IDX_E0AFAD4D979B1AD6 ON acc_journals (company_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_acc_journal_code_company ON acc_journals (code, company_id)');
        $this->addSql('COMMENT ON COLUMN acc_journals.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_journals.default_account_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_journals.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_journals.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_journals.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('CREATE TABLE acc_taxes (id UUID NOT NULL, account_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, name VARCHAR(100) NOT NULL, rate NUMERIC(5, 2) NOT NULL, scope VARCHAR(20) NOT NULL, active BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_B05F9AAE9B6B5FBA ON acc_taxes (account_id)');
        $this->addSql('CREATE INDEX IDX_B05F9AAEDE12AB56 ON acc_taxes (created_by)');
        $this->addSql('CREATE INDEX IDX_B05F9AAE16FE72E1 ON acc_taxes (updated_by)');
        $this->addSql('CREATE INDEX IDX_B05F9AAE979B1AD6 ON acc_taxes (company_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_acc_tax_name_company ON acc_taxes (name, company_id)');
        $this->addSql('COMMENT ON COLUMN acc_taxes.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_taxes.account_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_taxes.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_taxes.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_taxes.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_taxes.rate IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE acc_invoices (id UUID NOT NULL, customer_id UUID DEFAULT NULL, supplier_id UUID DEFAULT NULL, journal_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, number VARCHAR(30) DEFAULT NULL, type VARCHAR(30) NOT NULL, invoice_date DATE DEFAULT NULL, due_date DATE DEFAULT NULL, status VARCHAR(30) NOT NULL, currency VARCHAR(3) NOT NULL, reference VARCHAR(100) DEFAULT NULL, subtotal NUMERIC(15, 2) NOT NULL, tax_amount NUMERIC(15, 2) NOT NULL, total NUMERIC(15, 2) NOT NULL, amount_paid NUMERIC(15, 2) NOT NULL, notes TEXT DEFAULT NULL, posted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_9922D7199395C3F3 ON acc_invoices (customer_id)');
        $this->addSql('CREATE INDEX IDX_9922D7192ADD6D8C ON acc_invoices (supplier_id)');
        $this->addSql('CREATE INDEX IDX_9922D719478E8802 ON acc_invoices (journal_id)');
        $this->addSql('CREATE INDEX IDX_9922D719DE12AB56 ON acc_invoices (created_by)');
        $this->addSql('CREATE INDEX IDX_9922D71916FE72E1 ON acc_invoices (updated_by)');
        $this->addSql('CREATE INDEX IDX_9922D719979B1AD6 ON acc_invoices (company_id)');
        $this->addSql('CREATE INDEX idx_acc_invoice_status ON acc_invoices (status)');
        $this->addSql('CREATE INDEX idx_acc_invoice_type ON acc_invoices (type)');
        $this->addSql('CREATE UNIQUE INDEX uniq_acc_invoice_number_company ON acc_invoices (number, company_id)');
        $this->addSql('COMMENT ON COLUMN acc_invoices.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoices.customer_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoices.supplier_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoices.journal_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoices.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoices.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoices.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoices.subtotal IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoices.tax_amount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoices.total IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoices.amount_paid IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE acc_journal_entries (id UUID NOT NULL, journal_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, reference VARCHAR(30) DEFAULT NULL, entry_date DATE DEFAULT NULL, label VARCHAR(255) NOT NULL, status VARCHAR(30) NOT NULL, source_document VARCHAR(100) DEFAULT NULL, total_debit NUMERIC(15, 2) NOT NULL, total_credit NUMERIC(15, 2) NOT NULL, posted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_27779B2A478E8802 ON acc_journal_entries (journal_id)');
        $this->addSql('CREATE INDEX IDX_27779B2ADE12AB56 ON acc_journal_entries (created_by)');
        $this->addSql('CREATE INDEX IDX_27779B2A16FE72E1 ON acc_journal_entries (updated_by)');
        $this->addSql('CREATE INDEX IDX_27779B2A979B1AD6 ON acc_journal_entries (company_id)');
        $this->addSql('CREATE INDEX idx_acc_entry_date ON acc_journal_entries (entry_date)');
        $this->addSql('CREATE UNIQUE INDEX uniq_acc_entry_reference_company ON acc_journal_entries (reference, company_id)');
        $this->addSql('COMMENT ON COLUMN acc_journal_entries.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_journal_entries.journal_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_journal_entries.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_journal_entries.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_journal_entries.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_journal_entries.total_debit IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_journal_entries.total_credit IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE acc_invoice_lines (id UUID NOT NULL, invoice_id UUID DEFAULT NULL, product_id UUID DEFAULT NULL, account_id UUID DEFAULT NULL, description VARCHAR(255) NOT NULL, quantity NUMERIC(14, 3) NOT NULL, unit_price NUMERIC(15, 2) NOT NULL, discount NUMERIC(5, 2) NOT NULL, tax_rate NUMERIC(5, 2) NOT NULL, position INT NOT NULL, subtotal NUMERIC(15, 2) NOT NULL, tax_amount NUMERIC(15, 2) NOT NULL, total NUMERIC(15, 2) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_72569ED52989F1FD ON acc_invoice_lines (invoice_id)');
        $this->addSql('CREATE INDEX IDX_72569ED54584665A ON acc_invoice_lines (product_id)');
        $this->addSql('CREATE INDEX IDX_72569ED59B6B5FBA ON acc_invoice_lines (account_id)');
        $this->addSql('COMMENT ON COLUMN acc_invoice_lines.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoice_lines.invoice_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoice_lines.product_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoice_lines.account_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoice_lines.quantity IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoice_lines.unit_price IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoice_lines.discount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoice_lines.tax_rate IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoice_lines.subtotal IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoice_lines.tax_amount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_invoice_lines.total IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE acc_accounts (id UUID NOT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, code VARCHAR(20) NOT NULL, name VARCHAR(200) NOT NULL, type VARCHAR(30) NOT NULL, reconcilable BOOLEAN NOT NULL, active BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_39C56620DE12AB56 ON acc_accounts (created_by)');
        $this->addSql('CREATE INDEX IDX_39C5662016FE72E1 ON acc_accounts (updated_by)');
        $this->addSql('CREATE INDEX IDX_39C56620979B1AD6 ON acc_accounts (company_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_acc_account_code_company ON acc_accounts (code, company_id)');
        $this->addSql('COMMENT ON COLUMN acc_accounts.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_accounts.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_accounts.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_accounts.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('ALTER TABLE acc_journal_entry_lines ADD CONSTRAINT FK_2F97C49CBA364942 FOREIGN KEY (entry_id) REFERENCES acc_journal_entries (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_journal_entry_lines ADD CONSTRAINT FK_2F97C49C9B6B5FBA FOREIGN KEY (account_id) REFERENCES acc_accounts (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_payments ADD CONSTRAINT FK_96DF63BE2989F1FD FOREIGN KEY (invoice_id) REFERENCES acc_invoices (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_payments ADD CONSTRAINT FK_96DF63BE478E8802 FOREIGN KEY (journal_id) REFERENCES acc_journals (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_payments ADD CONSTRAINT FK_96DF63BEBA364942 FOREIGN KEY (entry_id) REFERENCES acc_journal_entries (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_payments ADD CONSTRAINT FK_96DF63BEDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_payments ADD CONSTRAINT FK_96DF63BE16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_payments ADD CONSTRAINT FK_96DF63BE979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_journals ADD CONSTRAINT FK_E0AFAD4DD3480BD9 FOREIGN KEY (default_account_id) REFERENCES acc_accounts (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_journals ADD CONSTRAINT FK_E0AFAD4DDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_journals ADD CONSTRAINT FK_E0AFAD4D16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_journals ADD CONSTRAINT FK_E0AFAD4D979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_taxes ADD CONSTRAINT FK_B05F9AAE9B6B5FBA FOREIGN KEY (account_id) REFERENCES acc_accounts (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_taxes ADD CONSTRAINT FK_B05F9AAEDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_taxes ADD CONSTRAINT FK_B05F9AAE16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_taxes ADD CONSTRAINT FK_B05F9AAE979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_invoices ADD CONSTRAINT FK_9922D7199395C3F3 FOREIGN KEY (customer_id) REFERENCES crm_customers (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_invoices ADD CONSTRAINT FK_9922D7192ADD6D8C FOREIGN KEY (supplier_id) REFERENCES pur_suppliers (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_invoices ADD CONSTRAINT FK_9922D719478E8802 FOREIGN KEY (journal_id) REFERENCES acc_journals (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_invoices ADD CONSTRAINT FK_9922D719DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_invoices ADD CONSTRAINT FK_9922D71916FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_invoices ADD CONSTRAINT FK_9922D719979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_journal_entries ADD CONSTRAINT FK_27779B2A478E8802 FOREIGN KEY (journal_id) REFERENCES acc_journals (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_journal_entries ADD CONSTRAINT FK_27779B2ADE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_journal_entries ADD CONSTRAINT FK_27779B2A16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_journal_entries ADD CONSTRAINT FK_27779B2A979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_invoice_lines ADD CONSTRAINT FK_72569ED52989F1FD FOREIGN KEY (invoice_id) REFERENCES acc_invoices (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_invoice_lines ADD CONSTRAINT FK_72569ED54584665A FOREIGN KEY (product_id) REFERENCES crm_products (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_invoice_lines ADD CONSTRAINT FK_72569ED59B6B5FBA FOREIGN KEY (account_id) REFERENCES acc_accounts (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_accounts ADD CONSTRAINT FK_39C56620DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_accounts ADD CONSTRAINT FK_39C5662016FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_accounts ADD CONSTRAINT FK_39C56620979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS acc_accounts CASCADE');
        $this->addSql('DROP TABLE IF EXISTS acc_invoice_lines CASCADE');
        $this->addSql('DROP TABLE IF EXISTS acc_journal_entries CASCADE');
        $this->addSql('DROP TABLE IF EXISTS acc_invoices CASCADE');
        $this->addSql('DROP TABLE IF EXISTS acc_taxes CASCADE');
        $this->addSql('DROP TABLE IF EXISTS acc_journals CASCADE');
        $this->addSql('DROP TABLE IF EXISTS acc_payments CASCADE');
        $this->addSql('DROP TABLE IF EXISTS acc_journal_entry_lines CASCADE');
    }
}
