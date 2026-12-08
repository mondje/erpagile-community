<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Comptabilité 1.6.0 : contrats de facturation récurrente et leurs lignes.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261115120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Comptabilité 1.6.0 : contrats de facturation récurrente et leurs lignes.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE acc_recurring_invoice_lines (id UUID NOT NULL, recurring_invoice_id UUID NOT NULL, product_id UUID DEFAULT NULL, analytic_account_id UUID DEFAULT NULL, description VARCHAR(255) NOT NULL, quantity NUMERIC(14, 3) NOT NULL, unit_price NUMERIC(15, 2) NOT NULL, discount NUMERIC(5, 2) NOT NULL, tax_rate NUMERIC(5, 2) NOT NULL, position INT NOT NULL, subtotal NUMERIC(15, 2) NOT NULL, tax_amount NUMERIC(15, 2) NOT NULL, total NUMERIC(15, 2) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_571D5BF49F85F85C ON acc_recurring_invoice_lines (recurring_invoice_id)');
        $this->addSql('CREATE INDEX IDX_571D5BF44584665A ON acc_recurring_invoice_lines (product_id)');
        $this->addSql('CREATE INDEX IDX_571D5BF434404A2D ON acc_recurring_invoice_lines (analytic_account_id)');
        $this->addSql('COMMENT ON COLUMN acc_recurring_invoice_lines.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_recurring_invoice_lines.recurring_invoice_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_recurring_invoice_lines.product_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_recurring_invoice_lines.analytic_account_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_recurring_invoice_lines.quantity IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_recurring_invoice_lines.unit_price IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_recurring_invoice_lines.discount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_recurring_invoice_lines.tax_rate IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_recurring_invoice_lines.subtotal IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_recurring_invoice_lines.tax_amount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_recurring_invoice_lines.total IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE acc_recurring_invoices (id UUID NOT NULL, customer_id UUID NOT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, number VARCHAR(30) DEFAULT NULL, name VARCHAR(150) NOT NULL, currency VARCHAR(3) NOT NULL, frequency VARCHAR(20) NOT NULL, interval_count SMALLINT NOT NULL, start_date DATE NOT NULL, end_date DATE DEFAULT NULL, next_date DATE DEFAULT NULL, occurrences INT NOT NULL, due_days SMALLINT NOT NULL, reference VARCHAR(100) DEFAULT NULL, notes TEXT DEFAULT NULL, auto_post BOOLEAN NOT NULL, auto_send BOOLEAN NOT NULL, status VARCHAR(20) NOT NULL, last_invoice_date DATE DEFAULT NULL, last_invoice_number VARCHAR(50) DEFAULT NULL, last_error VARCHAR(500) DEFAULT NULL, subtotal NUMERIC(15, 2) NOT NULL, tax_amount NUMERIC(15, 2) NOT NULL, total NUMERIC(15, 2) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_E1175F1C9395C3F3 ON acc_recurring_invoices (customer_id)');
        $this->addSql('CREATE INDEX IDX_E1175F1CDE12AB56 ON acc_recurring_invoices (created_by)');
        $this->addSql('CREATE INDEX IDX_E1175F1C16FE72E1 ON acc_recurring_invoices (updated_by)');
        $this->addSql('CREATE INDEX IDX_E1175F1C979B1AD6 ON acc_recurring_invoices (company_id)');
        $this->addSql('CREATE INDEX idx_acc_recurring_due ON acc_recurring_invoices (status, next_date)');
        $this->addSql('CREATE UNIQUE INDEX uniq_acc_recurring_number ON acc_recurring_invoices (company_id, number)');
        $this->addSql('COMMENT ON COLUMN acc_recurring_invoices.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_recurring_invoices.customer_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_recurring_invoices.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_recurring_invoices.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_recurring_invoices.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_recurring_invoices.subtotal IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_recurring_invoices.tax_amount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_recurring_invoices.total IS \'(DC2Type:numeric_float)\'');
        $this->addSql('ALTER TABLE acc_recurring_invoice_lines ADD CONSTRAINT FK_571D5BF49F85F85C FOREIGN KEY (recurring_invoice_id) REFERENCES acc_recurring_invoices (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_recurring_invoice_lines ADD CONSTRAINT FK_571D5BF44584665A FOREIGN KEY (product_id) REFERENCES crm_products (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_recurring_invoice_lines ADD CONSTRAINT FK_571D5BF434404A2D FOREIGN KEY (analytic_account_id) REFERENCES acc_analytic_accounts (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_recurring_invoices ADD CONSTRAINT FK_E1175F1C9395C3F3 FOREIGN KEY (customer_id) REFERENCES crm_customers (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_recurring_invoices ADD CONSTRAINT FK_E1175F1CDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_recurring_invoices ADD CONSTRAINT FK_E1175F1C16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_recurring_invoices ADD CONSTRAINT FK_E1175F1C979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE acc_recurring_invoice_lines');
        $this->addSql('DROP TABLE acc_recurring_invoices');
    }
}
