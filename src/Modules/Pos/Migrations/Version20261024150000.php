<?php

declare(strict_types=1);

namespace App\Modules\Pos\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Module Caisse : caisses, sessions, encaissements et remboursements,
 * mouvements d'espèces.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261024150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Caisse : tables pos_*.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE pos_payments (id UUID NOT NULL, session_id UUID DEFAULT NULL, refund_of_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, number VARCHAR(30) NOT NULL, paid_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, kind VARCHAR(30) NOT NULL, method VARCHAR(30) NOT NULL, amount NUMERIC(15, 2) NOT NULL, tendered NUMERIC(15, 2) DEFAULT NULL, change_given NUMERIC(15, 2) DEFAULT NULL, tax_amount NUMERIC(15, 2) NOT NULL, label VARCHAR(255) NOT NULL, source VARCHAR(30) NOT NULL, source_id VARCHAR(36) DEFAULT NULL, source_number VARCHAR(50) DEFAULT NULL, income_role VARCHAR(40) NOT NULL, reference VARCHAR(100) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_2CD6D102613FECDF ON pos_payments (session_id)');
        $this->addSql('CREATE INDEX IDX_2CD6D1022F8525EF ON pos_payments (refund_of_id)');
        $this->addSql('CREATE INDEX IDX_2CD6D102DE12AB56 ON pos_payments (created_by)');
        $this->addSql('CREATE INDEX IDX_2CD6D10216FE72E1 ON pos_payments (updated_by)');
        $this->addSql('CREATE INDEX IDX_2CD6D102979B1AD6 ON pos_payments (company_id)');
        $this->addSql('CREATE INDEX idx_pos_payment_source ON pos_payments (source, source_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_pos_payment_number_company ON pos_payments (number, company_id)');
        $this->addSql('COMMENT ON COLUMN pos_payments.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pos_payments.session_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pos_payments.refund_of_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pos_payments.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pos_payments.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pos_payments.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pos_payments.amount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN pos_payments.tendered IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN pos_payments.change_given IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN pos_payments.tax_amount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE pos_registers (id UUID NOT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, name VARCHAR(100) NOT NULL, code VARCHAR(20) NOT NULL, location VARCHAR(100) DEFAULT NULL, default_float NUMERIC(15, 2) NOT NULL, paper_width SMALLINT NOT NULL, receipt_header TEXT DEFAULT NULL, receipt_footer TEXT DEFAULT NULL, color VARCHAR(20) DEFAULT NULL, active BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_271BD6D0DE12AB56 ON pos_registers (created_by)');
        $this->addSql('CREATE INDEX IDX_271BD6D016FE72E1 ON pos_registers (updated_by)');
        $this->addSql('CREATE INDEX IDX_271BD6D0979B1AD6 ON pos_registers (company_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_pos_register_code_company ON pos_registers (code, company_id)');
        $this->addSql('COMMENT ON COLUMN pos_registers.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pos_registers.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pos_registers.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pos_registers.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pos_registers.default_float IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE pos_sessions (id UUID NOT NULL, register_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, number VARCHAR(30) NOT NULL, status VARCHAR(30) NOT NULL, opened_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, closed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, opening_float NUMERIC(15, 2) NOT NULL, counted_cash NUMERIC(15, 2) DEFAULT NULL, expected_cash NUMERIC(15, 2) DEFAULT NULL, difference NUMERIC(15, 2) DEFAULT NULL, currency VARCHAR(3) NOT NULL, opening_notes VARCHAR(255) DEFAULT NULL, closing_notes TEXT DEFAULT NULL, closed_by VARCHAR(100) DEFAULT NULL, journal_reference VARCHAR(50) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_D364D7234976CB7E ON pos_sessions (register_id)');
        $this->addSql('CREATE INDEX IDX_D364D723DE12AB56 ON pos_sessions (created_by)');
        $this->addSql('CREATE INDEX IDX_D364D72316FE72E1 ON pos_sessions (updated_by)');
        $this->addSql('CREATE INDEX IDX_D364D723979B1AD6 ON pos_sessions (company_id)');
        $this->addSql('CREATE INDEX idx_pos_session_status ON pos_sessions (status)');
        $this->addSql('CREATE UNIQUE INDEX uniq_pos_session_number_company ON pos_sessions (number, company_id)');
        $this->addSql('COMMENT ON COLUMN pos_sessions.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pos_sessions.register_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pos_sessions.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pos_sessions.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pos_sessions.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pos_sessions.opening_float IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN pos_sessions.counted_cash IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN pos_sessions.expected_cash IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN pos_sessions.difference IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE pos_movements (id UUID NOT NULL, session_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, moved_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, type VARCHAR(30) NOT NULL, amount NUMERIC(15, 2) NOT NULL, reason VARCHAR(255) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_1EB341C7613FECDF ON pos_movements (session_id)');
        $this->addSql('CREATE INDEX IDX_1EB341C7DE12AB56 ON pos_movements (created_by)');
        $this->addSql('CREATE INDEX IDX_1EB341C716FE72E1 ON pos_movements (updated_by)');
        $this->addSql('COMMENT ON COLUMN pos_movements.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pos_movements.session_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pos_movements.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pos_movements.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pos_movements.amount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('ALTER TABLE pos_payments ADD CONSTRAINT FK_2CD6D102613FECDF FOREIGN KEY (session_id) REFERENCES pos_sessions (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pos_payments ADD CONSTRAINT FK_2CD6D1022F8525EF FOREIGN KEY (refund_of_id) REFERENCES pos_payments (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pos_payments ADD CONSTRAINT FK_2CD6D102DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pos_payments ADD CONSTRAINT FK_2CD6D10216FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pos_payments ADD CONSTRAINT FK_2CD6D102979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pos_registers ADD CONSTRAINT FK_271BD6D0DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pos_registers ADD CONSTRAINT FK_271BD6D016FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pos_registers ADD CONSTRAINT FK_271BD6D0979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pos_sessions ADD CONSTRAINT FK_D364D7234976CB7E FOREIGN KEY (register_id) REFERENCES pos_registers (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pos_sessions ADD CONSTRAINT FK_D364D723DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pos_sessions ADD CONSTRAINT FK_D364D72316FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pos_sessions ADD CONSTRAINT FK_D364D723979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pos_movements ADD CONSTRAINT FK_1EB341C7613FECDF FOREIGN KEY (session_id) REFERENCES pos_sessions (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pos_movements ADD CONSTRAINT FK_1EB341C7DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pos_movements ADD CONSTRAINT FK_1EB341C716FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS pos_movements CASCADE');
        $this->addSql('DROP TABLE IF EXISTS pos_sessions CASCADE');
        $this->addSql('DROP TABLE IF EXISTS pos_registers CASCADE');
        $this->addSql('DROP TABLE IF EXISTS pos_payments CASCADE');
    }
}
