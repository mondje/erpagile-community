<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Exercices comptables (clôture, verrouillage), nature des écritures de fin
 * d'exercice et lettrage des lignes de tiers.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261003120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Exercices comptables, écritures de clôture et d\'à-nouveaux, lettrage.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE acc_fiscal_years (id UUID NOT NULL, closing_entry_id UUID DEFAULT NULL, opening_entry_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, name VARCHAR(60) NOT NULL, start_date DATE DEFAULT NULL, end_date DATE DEFAULT NULL, status VARCHAR(20) NOT NULL, locked_until DATE DEFAULT NULL, closed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_AA54F13CD0135990 ON acc_fiscal_years (closing_entry_id)');
        $this->addSql('CREATE INDEX IDX_AA54F13C57BAA0CC ON acc_fiscal_years (opening_entry_id)');
        $this->addSql('CREATE INDEX IDX_AA54F13CDE12AB56 ON acc_fiscal_years (created_by)');
        $this->addSql('CREATE INDEX IDX_AA54F13C16FE72E1 ON acc_fiscal_years (updated_by)');
        $this->addSql('CREATE INDEX IDX_AA54F13C979B1AD6 ON acc_fiscal_years (company_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_acc_fiscal_year_start_company ON acc_fiscal_years (start_date, company_id)');
        $this->addSql('COMMENT ON COLUMN acc_fiscal_years.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_fiscal_years.closing_entry_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_fiscal_years.opening_entry_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_fiscal_years.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_fiscal_years.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN acc_fiscal_years.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('ALTER TABLE acc_fiscal_years ADD CONSTRAINT FK_AA54F13CD0135990 FOREIGN KEY (closing_entry_id) REFERENCES acc_journal_entries (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_fiscal_years ADD CONSTRAINT FK_AA54F13C57BAA0CC FOREIGN KEY (opening_entry_id) REFERENCES acc_journal_entries (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_fiscal_years ADD CONSTRAINT FK_AA54F13CDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_fiscal_years ADD CONSTRAINT FK_AA54F13C16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_fiscal_years ADD CONSTRAINT FK_AA54F13C979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE acc_journal_entry_lines ADD reconcile_code VARCHAR(20) DEFAULT NULL');
        $this->addSql('ALTER TABLE acc_journal_entry_lines ADD reconciled_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE acc_journal_entries ADD kind VARCHAR(20) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_acc_line_reconcile ON acc_journal_entry_lines (reconcile_code)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_acc_line_reconcile');
        $this->addSql('ALTER TABLE acc_journal_entry_lines DROP reconcile_code');
        $this->addSql('ALTER TABLE acc_journal_entry_lines DROP reconciled_at');
        $this->addSql('ALTER TABLE acc_journal_entries DROP kind');
        $this->addSql('DROP TABLE acc_fiscal_years');
    }
}
