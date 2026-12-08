<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Banque : comptes bancaires, relevés et leurs lignes, rapprochements avec les écritures.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261111100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Comptes bancaires, relevés et rapprochement bancaire.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE acc_bank_accounts (id UUID NOT NULL, journal_id UUID NOT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, name VARCHAR(100) NOT NULL, bank_name VARCHAR(100) DEFAULT NULL, account_number VARCHAR(60) DEFAULT NULL, currency VARCHAR(3) NOT NULL, active BOOLEAN DEFAULT true NOT NULL, notes TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_FB05C6DD478E8802 ON acc_bank_accounts (journal_id)');
        $this->addSql('CREATE INDEX IDX_FB05C6DDDE12AB56 ON acc_bank_accounts (created_by)');
        $this->addSql('CREATE INDEX IDX_FB05C6DD16FE72E1 ON acc_bank_accounts (updated_by)');
        $this->addSql('CREATE INDEX IDX_FB05C6DD979B1AD6 ON acc_bank_accounts (company_id)');
        $this->addSql('COMMENT ON COLUMN acc_bank_accounts.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_bank_accounts.journal_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_bank_accounts.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_bank_accounts.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_bank_accounts.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('CREATE TABLE acc_bank_statement_lines (id UUID NOT NULL, statement_id UUID NOT NULL, line_date DATE NOT NULL, label VARCHAR(255) NOT NULL, reference VARCHAR(100) DEFAULT NULL, partner VARCHAR(150) DEFAULT NULL, amount NUMERIC(18, 2) NOT NULL, status VARCHAR(20) NOT NULL, external_id VARCHAR(100) DEFAULT NULL, position INT DEFAULT 0 NOT NULL, matched_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_8E1B22DE849CB65B ON acc_bank_statement_lines (statement_id)');
        $this->addSql('CREATE INDEX idx_acc_bank_lines_external ON acc_bank_statement_lines (external_id)');
        $this->addSql('COMMENT ON COLUMN acc_bank_statement_lines.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_bank_statement_lines.statement_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_bank_statement_lines.amount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE acc_bank_line_matches (bank_line_id UUID NOT NULL, entry_line_id UUID NOT NULL, PRIMARY KEY(bank_line_id, entry_line_id))');
        $this->addSql('CREATE INDEX IDX_2D24851563EF1DEC ON acc_bank_line_matches (bank_line_id)');
        $this->addSql('CREATE INDEX IDX_2D248515619DDAD5 ON acc_bank_line_matches (entry_line_id)');
        $this->addSql('COMMENT ON COLUMN acc_bank_line_matches.bank_line_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_bank_line_matches.entry_line_id IS \'(DC2Type:uuid)\'');
        $this->addSql('CREATE TABLE acc_bank_statements (id UUID NOT NULL, bank_account_id UUID NOT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, reference VARCHAR(40) DEFAULT NULL, period_start DATE DEFAULT NULL, statement_date DATE NOT NULL, opening_balance NUMERIC(18, 2) DEFAULT \'0\' NOT NULL, closing_balance NUMERIC(18, 2) DEFAULT \'0\' NOT NULL, status VARCHAR(20) NOT NULL, closed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_F13C60EF12CB990C ON acc_bank_statements (bank_account_id)');
        $this->addSql('CREATE INDEX IDX_F13C60EFDE12AB56 ON acc_bank_statements (created_by)');
        $this->addSql('CREATE INDEX IDX_F13C60EF16FE72E1 ON acc_bank_statements (updated_by)');
        $this->addSql('CREATE INDEX IDX_F13C60EF979B1AD6 ON acc_bank_statements (company_id)');
        $this->addSql('CREATE INDEX idx_acc_bank_statements_account ON acc_bank_statements (bank_account_id, statement_date)');
        $this->addSql('COMMENT ON COLUMN acc_bank_statements.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_bank_statements.bank_account_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_bank_statements.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_bank_statements.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_bank_statements.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_bank_statements.opening_balance IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN acc_bank_statements.closing_balance IS \'(DC2Type:numeric_float)\'');
        $this->addSql('ALTER TABLE acc_bank_accounts ADD CONSTRAINT FK_FB05C6DD478E8802 FOREIGN KEY (journal_id) REFERENCES acc_journals (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_bank_accounts ADD CONSTRAINT FK_FB05C6DDDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_bank_accounts ADD CONSTRAINT FK_FB05C6DD16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_bank_accounts ADD CONSTRAINT FK_FB05C6DD979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_bank_statement_lines ADD CONSTRAINT FK_8E1B22DE849CB65B FOREIGN KEY (statement_id) REFERENCES acc_bank_statements (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_bank_line_matches ADD CONSTRAINT FK_2D24851563EF1DEC FOREIGN KEY (bank_line_id) REFERENCES acc_bank_statement_lines (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_bank_line_matches ADD CONSTRAINT FK_2D248515619DDAD5 FOREIGN KEY (entry_line_id) REFERENCES acc_journal_entry_lines (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_bank_statements ADD CONSTRAINT FK_F13C60EF12CB990C FOREIGN KEY (bank_account_id) REFERENCES acc_bank_accounts (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_bank_statements ADD CONSTRAINT FK_F13C60EFDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_bank_statements ADD CONSTRAINT FK_F13C60EF16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_bank_statements ADD CONSTRAINT FK_F13C60EF979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE acc_bank_line_matches');
        $this->addSql('DROP TABLE acc_bank_statement_lines');
        $this->addSql('DROP TABLE acc_bank_statements');
        $this->addSql('DROP TABLE acc_bank_accounts');
    }
}
