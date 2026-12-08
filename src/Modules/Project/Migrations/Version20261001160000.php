<?php

declare(strict_types=1);

namespace App\Modules\Project\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Schéma du module Projets : projets, tâches et feuilles de temps.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261001160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Schéma du module Projets : projets, tâches et feuilles de temps.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE prj_projects (id UUID NOT NULL, customer_id UUID DEFAULT NULL, manager_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, name VARCHAR(200) NOT NULL, code VARCHAR(20) DEFAULT NULL, status VARCHAR(30) NOT NULL, start_date DATE DEFAULT NULL, end_date DATE DEFAULT NULL, budget NUMERIC(15, 2) DEFAULT NULL, currency VARCHAR(3) NOT NULL, color VARCHAR(20) DEFAULT NULL, description TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_AB4EDA7A9395C3F3 ON prj_projects (customer_id)');
        $this->addSql('CREATE INDEX IDX_AB4EDA7A783E3463 ON prj_projects (manager_id)');
        $this->addSql('CREATE INDEX IDX_AB4EDA7ADE12AB56 ON prj_projects (created_by)');
        $this->addSql('CREATE INDEX IDX_AB4EDA7A16FE72E1 ON prj_projects (updated_by)');
        $this->addSql('CREATE INDEX IDX_AB4EDA7A979B1AD6 ON prj_projects (company_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_prj_project_code_company ON prj_projects (code, company_id)');
        $this->addSql('COMMENT ON COLUMN prj_projects.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN prj_projects.customer_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN prj_projects.manager_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN prj_projects.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN prj_projects.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN prj_projects.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN prj_projects.budget IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE prj_tasks (id UUID NOT NULL, project_id UUID DEFAULT NULL, assignee_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, title VARCHAR(255) NOT NULL, stage VARCHAR(30) NOT NULL, priority VARCHAR(30) NOT NULL, deadline DATE DEFAULT NULL, estimated_hours NUMERIC(7, 2) DEFAULT NULL, tags VARCHAR(255) DEFAULT NULL, description TEXT DEFAULT NULL, completed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_BCBB7A95166D1F9C ON prj_tasks (project_id)');
        $this->addSql('CREATE INDEX IDX_BCBB7A9559EC7D60 ON prj_tasks (assignee_id)');
        $this->addSql('CREATE INDEX IDX_BCBB7A95DE12AB56 ON prj_tasks (created_by)');
        $this->addSql('CREATE INDEX IDX_BCBB7A9516FE72E1 ON prj_tasks (updated_by)');
        $this->addSql('CREATE INDEX IDX_BCBB7A95979B1AD6 ON prj_tasks (company_id)');
        $this->addSql('CREATE INDEX idx_prj_task_stage ON prj_tasks (stage)');
        $this->addSql('COMMENT ON COLUMN prj_tasks.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN prj_tasks.project_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN prj_tasks.assignee_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN prj_tasks.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN prj_tasks.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN prj_tasks.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN prj_tasks.estimated_hours IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE prj_timesheets (id UUID NOT NULL, task_id UUID DEFAULT NULL, user_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, work_date DATE DEFAULT NULL, hours NUMERIC(5, 2) NOT NULL, description VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_B112BB9E8DB60186 ON prj_timesheets (task_id)');
        $this->addSql('CREATE INDEX IDX_B112BB9EA76ED395 ON prj_timesheets (user_id)');
        $this->addSql('CREATE INDEX IDX_B112BB9EDE12AB56 ON prj_timesheets (created_by)');
        $this->addSql('CREATE INDEX IDX_B112BB9E16FE72E1 ON prj_timesheets (updated_by)');
        $this->addSql('CREATE INDEX IDX_B112BB9E979B1AD6 ON prj_timesheets (company_id)');
        $this->addSql('CREATE INDEX idx_prj_timesheet_date ON prj_timesheets (work_date)');
        $this->addSql('COMMENT ON COLUMN prj_timesheets.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN prj_timesheets.task_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN prj_timesheets.user_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN prj_timesheets.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN prj_timesheets.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN prj_timesheets.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN prj_timesheets.hours IS \'(DC2Type:numeric_float)\'');
        $this->addSql('ALTER TABLE prj_projects ADD CONSTRAINT FK_AB4EDA7A9395C3F3 FOREIGN KEY (customer_id) REFERENCES crm_customers (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE prj_projects ADD CONSTRAINT FK_AB4EDA7A783E3463 FOREIGN KEY (manager_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE prj_projects ADD CONSTRAINT FK_AB4EDA7ADE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE prj_projects ADD CONSTRAINT FK_AB4EDA7A16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE prj_projects ADD CONSTRAINT FK_AB4EDA7A979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE prj_tasks ADD CONSTRAINT FK_BCBB7A95166D1F9C FOREIGN KEY (project_id) REFERENCES prj_projects (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE prj_tasks ADD CONSTRAINT FK_BCBB7A9559EC7D60 FOREIGN KEY (assignee_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE prj_tasks ADD CONSTRAINT FK_BCBB7A95DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE prj_tasks ADD CONSTRAINT FK_BCBB7A9516FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE prj_tasks ADD CONSTRAINT FK_BCBB7A95979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE prj_timesheets ADD CONSTRAINT FK_B112BB9E8DB60186 FOREIGN KEY (task_id) REFERENCES prj_tasks (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE prj_timesheets ADD CONSTRAINT FK_B112BB9EA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE prj_timesheets ADD CONSTRAINT FK_B112BB9EDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE prj_timesheets ADD CONSTRAINT FK_B112BB9E16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE prj_timesheets ADD CONSTRAINT FK_B112BB9E979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS prj_timesheets CASCADE');
        $this->addSql('DROP TABLE IF EXISTS prj_tasks CASCADE');
        $this->addSql('DROP TABLE IF EXISTS prj_projects CASCADE');
    }
}
