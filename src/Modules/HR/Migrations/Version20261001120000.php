<?php

declare(strict_types=1);

namespace App\Modules\HR\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Schéma du module RH : employés, congés, recrutement, notes de frais, présences.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261001120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Schéma du module RH : employés, congés, recrutement, notes de frais, présences.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE hr_attendances (id UUID NOT NULL, employee_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, work_date DATE DEFAULT NULL, check_in TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, check_out TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, worked_hours NUMERIC(5, 2) NOT NULL, note VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_D94DA528C03F15C ON hr_attendances (employee_id)');
        $this->addSql('CREATE INDEX IDX_D94DA52DE12AB56 ON hr_attendances (created_by)');
        $this->addSql('CREATE INDEX IDX_D94DA5216FE72E1 ON hr_attendances (updated_by)');
        $this->addSql('CREATE INDEX IDX_D94DA52979B1AD6 ON hr_attendances (company_id)');
        $this->addSql('CREATE INDEX idx_hr_attendance_day ON hr_attendances (work_date)');
        $this->addSql('COMMENT ON COLUMN hr_attendances.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_attendances.employee_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_attendances.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_attendances.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_attendances.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_attendances.worked_hours IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE hr_applicants (id UUID NOT NULL, job_position_id UUID DEFAULT NULL, employee_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, email VARCHAR(180) DEFAULT NULL, phone VARCHAR(30) DEFAULT NULL, stage VARCHAR(30) NOT NULL, source VARCHAR(100) DEFAULT NULL, expected_salary NUMERIC(15, 2) DEFAULT NULL, availability_date DATE DEFAULT NULL, rating INT NOT NULL, linkedin_url VARCHAR(255) DEFAULT NULL, notes TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_E496DB95BEE8350F ON hr_applicants (job_position_id)');
        $this->addSql('CREATE INDEX IDX_E496DB958C03F15C ON hr_applicants (employee_id)');
        $this->addSql('CREATE INDEX IDX_E496DB95DE12AB56 ON hr_applicants (created_by)');
        $this->addSql('CREATE INDEX IDX_E496DB9516FE72E1 ON hr_applicants (updated_by)');
        $this->addSql('CREATE INDEX IDX_E496DB95979B1AD6 ON hr_applicants (company_id)');
        $this->addSql('CREATE INDEX idx_hr_applicant_stage ON hr_applicants (stage)');
        $this->addSql('COMMENT ON COLUMN hr_applicants.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_applicants.job_position_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_applicants.employee_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_applicants.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_applicants.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_applicants.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_applicants.expected_salary IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE hr_leave_requests (id UUID NOT NULL, employee_id UUID DEFAULT NULL, leave_type_id UUID DEFAULT NULL, decided_by_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, start_date DATE DEFAULT NULL, end_date DATE DEFAULT NULL, half_day BOOLEAN NOT NULL, days NUMERIC(6, 1) NOT NULL, reason TEXT DEFAULT NULL, status VARCHAR(30) NOT NULL, decided_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, decision_comment TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_4ADBDFCD8C03F15C ON hr_leave_requests (employee_id)');
        $this->addSql('CREATE INDEX IDX_4ADBDFCD8313F474 ON hr_leave_requests (leave_type_id)');
        $this->addSql('CREATE INDEX IDX_4ADBDFCDE26B496B ON hr_leave_requests (decided_by_id)');
        $this->addSql('CREATE INDEX IDX_4ADBDFCDDE12AB56 ON hr_leave_requests (created_by)');
        $this->addSql('CREATE INDEX IDX_4ADBDFCD16FE72E1 ON hr_leave_requests (updated_by)');
        $this->addSql('CREATE INDEX IDX_4ADBDFCD979B1AD6 ON hr_leave_requests (company_id)');
        $this->addSql('CREATE INDEX idx_hr_leave_status ON hr_leave_requests (status)');
        $this->addSql('COMMENT ON COLUMN hr_leave_requests.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_leave_requests.employee_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_leave_requests.leave_type_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_leave_requests.decided_by_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_leave_requests.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_leave_requests.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_leave_requests.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_leave_requests.days IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE hr_employees (id UUID NOT NULL, department_id UUID DEFAULT NULL, manager_id UUID DEFAULT NULL, user_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, employee_number VARCHAR(30) DEFAULT NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, work_email VARCHAR(180) DEFAULT NULL, work_phone VARCHAR(30) DEFAULT NULL, mobile_phone VARCHAR(30) DEFAULT NULL, job_title VARCHAR(150) DEFAULT NULL, hire_date DATE DEFAULT NULL, end_date DATE DEFAULT NULL, contract_type VARCHAR(30) NOT NULL, status VARCHAR(30) NOT NULL, gender VARCHAR(30) DEFAULT NULL, birth_date DATE DEFAULT NULL, nationality VARCHAR(80) DEFAULT NULL, address VARCHAR(255) DEFAULT NULL, city VARCHAR(100) DEFAULT NULL, country VARCHAR(100) DEFAULT NULL, emergency_contact_name VARCHAR(150) DEFAULT NULL, emergency_contact_phone VARCHAR(30) DEFAULT NULL, salary NUMERIC(15, 2) DEFAULT NULL, currency VARCHAR(3) NOT NULL, annual_leave_days NUMERIC(5, 1) NOT NULL, notes TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_E7513DC0AE80F5DF ON hr_employees (department_id)');
        $this->addSql('CREATE INDEX IDX_E7513DC0783E3463 ON hr_employees (manager_id)');
        $this->addSql('CREATE INDEX IDX_E7513DC0A76ED395 ON hr_employees (user_id)');
        $this->addSql('CREATE INDEX IDX_E7513DC0DE12AB56 ON hr_employees (created_by)');
        $this->addSql('CREATE INDEX IDX_E7513DC016FE72E1 ON hr_employees (updated_by)');
        $this->addSql('CREATE INDEX IDX_E7513DC0979B1AD6 ON hr_employees (company_id)');
        $this->addSql('CREATE INDEX idx_hr_employee_status ON hr_employees (status)');
        $this->addSql('CREATE UNIQUE INDEX uniq_hr_employee_number_company ON hr_employees (employee_number, company_id)');
        $this->addSql('COMMENT ON COLUMN hr_employees.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_employees.department_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_employees.manager_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_employees.user_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_employees.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_employees.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_employees.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_employees.salary IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN hr_employees.annual_leave_days IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE hr_leave_types (id UUID NOT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, name VARCHAR(100) NOT NULL, code VARCHAR(30) NOT NULL, color VARCHAR(20) DEFAULT NULL, paid BOOLEAN NOT NULL, deducts_from_balance BOOLEAN NOT NULL, requires_approval BOOLEAN NOT NULL, max_days_per_request NUMERIC(5, 1) DEFAULT NULL, active BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_D1B851CDE12AB56 ON hr_leave_types (created_by)');
        $this->addSql('CREATE INDEX IDX_D1B851C16FE72E1 ON hr_leave_types (updated_by)');
        $this->addSql('CREATE INDEX IDX_D1B851C979B1AD6 ON hr_leave_types (company_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_hr_leave_type_code_company ON hr_leave_types (code, company_id)');
        $this->addSql('COMMENT ON COLUMN hr_leave_types.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_leave_types.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_leave_types.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_leave_types.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_leave_types.max_days_per_request IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE hr_job_positions (id UUID NOT NULL, department_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, title VARCHAR(150) NOT NULL, location VARCHAR(150) DEFAULT NULL, contract_type VARCHAR(30) NOT NULL, openings INT NOT NULL, status VARCHAR(30) NOT NULL, salary_min NUMERIC(15, 2) DEFAULT NULL, salary_max NUMERIC(15, 2) DEFAULT NULL, currency VARCHAR(3) NOT NULL, deadline DATE DEFAULT NULL, description TEXT DEFAULT NULL, requirements TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_67F70124AE80F5DF ON hr_job_positions (department_id)');
        $this->addSql('CREATE INDEX IDX_67F70124DE12AB56 ON hr_job_positions (created_by)');
        $this->addSql('CREATE INDEX IDX_67F7012416FE72E1 ON hr_job_positions (updated_by)');
        $this->addSql('CREATE INDEX IDX_67F70124979B1AD6 ON hr_job_positions (company_id)');
        $this->addSql('COMMENT ON COLUMN hr_job_positions.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_job_positions.department_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_job_positions.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_job_positions.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_job_positions.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_job_positions.salary_min IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN hr_job_positions.salary_max IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE hr_expenses (id UUID NOT NULL, employee_id UUID DEFAULT NULL, decided_by_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, title VARCHAR(150) NOT NULL, expense_date DATE DEFAULT NULL, category VARCHAR(30) NOT NULL, amount NUMERIC(15, 2) NOT NULL, currency VARCHAR(3) NOT NULL, description TEXT DEFAULT NULL, status VARCHAR(30) NOT NULL, decided_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, paid_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_9F7331A18C03F15C ON hr_expenses (employee_id)');
        $this->addSql('CREATE INDEX IDX_9F7331A1E26B496B ON hr_expenses (decided_by_id)');
        $this->addSql('CREATE INDEX IDX_9F7331A1DE12AB56 ON hr_expenses (created_by)');
        $this->addSql('CREATE INDEX IDX_9F7331A116FE72E1 ON hr_expenses (updated_by)');
        $this->addSql('CREATE INDEX IDX_9F7331A1979B1AD6 ON hr_expenses (company_id)');
        $this->addSql('COMMENT ON COLUMN hr_expenses.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_expenses.employee_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_expenses.decided_by_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_expenses.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_expenses.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_expenses.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN hr_expenses.amount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('ALTER TABLE hr_attendances ADD CONSTRAINT FK_D94DA528C03F15C FOREIGN KEY (employee_id) REFERENCES hr_employees (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_attendances ADD CONSTRAINT FK_D94DA52DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_attendances ADD CONSTRAINT FK_D94DA5216FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_attendances ADD CONSTRAINT FK_D94DA52979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_applicants ADD CONSTRAINT FK_E496DB95BEE8350F FOREIGN KEY (job_position_id) REFERENCES hr_job_positions (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_applicants ADD CONSTRAINT FK_E496DB958C03F15C FOREIGN KEY (employee_id) REFERENCES hr_employees (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_applicants ADD CONSTRAINT FK_E496DB95DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_applicants ADD CONSTRAINT FK_E496DB9516FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_applicants ADD CONSTRAINT FK_E496DB95979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_leave_requests ADD CONSTRAINT FK_4ADBDFCD8C03F15C FOREIGN KEY (employee_id) REFERENCES hr_employees (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_leave_requests ADD CONSTRAINT FK_4ADBDFCD8313F474 FOREIGN KEY (leave_type_id) REFERENCES hr_leave_types (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_leave_requests ADD CONSTRAINT FK_4ADBDFCDE26B496B FOREIGN KEY (decided_by_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_leave_requests ADD CONSTRAINT FK_4ADBDFCDDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_leave_requests ADD CONSTRAINT FK_4ADBDFCD16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_leave_requests ADD CONSTRAINT FK_4ADBDFCD979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_employees ADD CONSTRAINT FK_E7513DC0AE80F5DF FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_employees ADD CONSTRAINT FK_E7513DC0783E3463 FOREIGN KEY (manager_id) REFERENCES hr_employees (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_employees ADD CONSTRAINT FK_E7513DC0A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_employees ADD CONSTRAINT FK_E7513DC0DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_employees ADD CONSTRAINT FK_E7513DC016FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_employees ADD CONSTRAINT FK_E7513DC0979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_leave_types ADD CONSTRAINT FK_D1B851CDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_leave_types ADD CONSTRAINT FK_D1B851C16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_leave_types ADD CONSTRAINT FK_D1B851C979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_job_positions ADD CONSTRAINT FK_67F70124AE80F5DF FOREIGN KEY (department_id) REFERENCES departments (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_job_positions ADD CONSTRAINT FK_67F70124DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_job_positions ADD CONSTRAINT FK_67F7012416FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_job_positions ADD CONSTRAINT FK_67F70124979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_expenses ADD CONSTRAINT FK_9F7331A18C03F15C FOREIGN KEY (employee_id) REFERENCES hr_employees (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_expenses ADD CONSTRAINT FK_9F7331A1E26B496B FOREIGN KEY (decided_by_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_expenses ADD CONSTRAINT FK_9F7331A1DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_expenses ADD CONSTRAINT FK_9F7331A116FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE hr_expenses ADD CONSTRAINT FK_9F7331A1979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS hr_expenses CASCADE');
        $this->addSql('DROP TABLE IF EXISTS hr_job_positions CASCADE');
        $this->addSql('DROP TABLE IF EXISTS hr_leave_types CASCADE');
        $this->addSql('DROP TABLE IF EXISTS hr_employees CASCADE');
        $this->addSql('DROP TABLE IF EXISTS hr_leave_requests CASCADE');
        $this->addSql('DROP TABLE IF EXISTS hr_applicants CASCADE');
        $this->addSql('DROP TABLE IF EXISTS hr_attendances CASCADE');
    }
}
