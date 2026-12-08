<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Comptabilité 1.5.0 : axes et comptes analytiques, budgets, compte analytique des lignes de facture et d'écriture.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261111190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Comptabilité 1.5.0 : axes et comptes analytiques, budgets, compte analytique des lignes de facture et d\'écriture.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE acc_analytic_accounts (id UUID NOT NULL, plan_id UUID NOT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, code VARCHAR(30) NOT NULL, name VARCHAR(150) NOT NULL, active BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_2ED9744BE899029B ON acc_analytic_accounts (plan_id)');
        $this->addSql('CREATE INDEX IDX_2ED9744BDE12AB56 ON acc_analytic_accounts (created_by)');
        $this->addSql('CREATE INDEX IDX_2ED9744B16FE72E1 ON acc_analytic_accounts (updated_by)');
        $this->addSql('CREATE INDEX IDX_2ED9744B979B1AD6 ON acc_analytic_accounts (company_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_acc_analytic_code ON acc_analytic_accounts (company_id, code)');
        $this->addSql('COMMENT ON COLUMN acc_analytic_accounts.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_analytic_accounts.plan_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_analytic_accounts.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_analytic_accounts.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_analytic_accounts.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('CREATE TABLE acc_budget_lines (id UUID NOT NULL, budget_id UUID NOT NULL, account_id UUID NOT NULL, amount NUMERIC(15, 2) NOT NULL, note VARCHAR(255) DEFAULT NULL, position INT NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_A952EF6036ABA6B8 ON acc_budget_lines (budget_id)');
        $this->addSql('CREATE INDEX IDX_A952EF609B6B5FBA ON acc_budget_lines (account_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_acc_budget_line_account ON acc_budget_lines (budget_id, account_id)');
        $this->addSql('COMMENT ON COLUMN acc_budget_lines.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_budget_lines.budget_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_budget_lines.account_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_budget_lines.amount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE acc_analytic_plans (id UUID NOT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, name VARCHAR(100) NOT NULL, description VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_55EF3B08DE12AB56 ON acc_analytic_plans (created_by)');
        $this->addSql('CREATE INDEX IDX_55EF3B0816FE72E1 ON acc_analytic_plans (updated_by)');
        $this->addSql('CREATE INDEX IDX_55EF3B08979B1AD6 ON acc_analytic_plans (company_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_acc_analytic_plan ON acc_analytic_plans (company_id, name)');
        $this->addSql('COMMENT ON COLUMN acc_analytic_plans.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_analytic_plans.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_analytic_plans.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_analytic_plans.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('CREATE TABLE acc_budgets (id UUID NOT NULL, analytic_account_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, name VARCHAR(150) NOT NULL, date_from DATE NOT NULL, date_to DATE NOT NULL, notes TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_6823515A34404A2D ON acc_budgets (analytic_account_id)');
        $this->addSql('CREATE INDEX IDX_6823515ADE12AB56 ON acc_budgets (created_by)');
        $this->addSql('CREATE INDEX IDX_6823515A16FE72E1 ON acc_budgets (updated_by)');
        $this->addSql('CREATE INDEX IDX_6823515A979B1AD6 ON acc_budgets (company_id)');
        $this->addSql('COMMENT ON COLUMN acc_budgets.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_budgets.analytic_account_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_budgets.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_budgets.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_budgets.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('ALTER TABLE acc_analytic_accounts ADD CONSTRAINT FK_2ED9744BE899029B FOREIGN KEY (plan_id) REFERENCES acc_analytic_plans (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_analytic_accounts ADD CONSTRAINT FK_2ED9744BDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_analytic_accounts ADD CONSTRAINT FK_2ED9744B16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_analytic_accounts ADD CONSTRAINT FK_2ED9744B979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_budget_lines ADD CONSTRAINT FK_A952EF6036ABA6B8 FOREIGN KEY (budget_id) REFERENCES acc_budgets (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_budget_lines ADD CONSTRAINT FK_A952EF609B6B5FBA FOREIGN KEY (account_id) REFERENCES acc_accounts (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_analytic_plans ADD CONSTRAINT FK_55EF3B08DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_analytic_plans ADD CONSTRAINT FK_55EF3B0816FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_analytic_plans ADD CONSTRAINT FK_55EF3B08979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_budgets ADD CONSTRAINT FK_6823515A34404A2D FOREIGN KEY (analytic_account_id) REFERENCES acc_analytic_accounts (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_budgets ADD CONSTRAINT FK_6823515ADE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_budgets ADD CONSTRAINT FK_6823515A16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_budgets ADD CONSTRAINT FK_6823515A979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_journal_entry_lines ADD analytic_account_id UUID DEFAULT NULL');
        $this->addSql('COMMENT ON COLUMN acc_journal_entry_lines.analytic_account_id IS \'(DC2Type:uuid)\'');
        $this->addSql('ALTER TABLE acc_journal_entry_lines ADD CONSTRAINT FK_2F97C49C34404A2D FOREIGN KEY (analytic_account_id) REFERENCES acc_analytic_accounts (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX IDX_2F97C49C34404A2D ON acc_journal_entry_lines (analytic_account_id)');
        $this->addSql('ALTER TABLE acc_invoice_lines ADD analytic_account_id UUID DEFAULT NULL');
        $this->addSql('COMMENT ON COLUMN acc_invoice_lines.analytic_account_id IS \'(DC2Type:uuid)\'');
        $this->addSql('ALTER TABLE acc_invoice_lines ADD CONSTRAINT FK_72569ED534404A2D FOREIGN KEY (analytic_account_id) REFERENCES acc_analytic_accounts (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX IDX_72569ED534404A2D ON acc_invoice_lines (analytic_account_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE acc_invoice_lines DROP COLUMN analytic_account_id');
        $this->addSql('ALTER TABLE acc_journal_entry_lines DROP COLUMN analytic_account_id');
        $this->addSql('DROP TABLE acc_budget_lines');
        $this->addSql('DROP TABLE acc_budgets');
        $this->addSql('DROP TABLE acc_analytic_accounts');
        $this->addSql('DROP TABLE acc_analytic_plans');
    }
}
