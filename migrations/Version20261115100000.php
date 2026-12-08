<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Tâches automatiques : état de chaque tâche et journal des exécutions.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261115100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tâches automatiques (scheduled_jobs, scheduled_job_runs).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE scheduled_jobs (name VARCHAR(80) NOT NULL, enabled BOOLEAN NOT NULL, rule VARCHAR(40) NOT NULL, options JSON NOT NULL, next_run_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, last_run_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, last_status VARCHAR(10) DEFAULT NULL, requested BOOLEAN DEFAULT false NOT NULL, run_count INT NOT NULL, fail_count INT NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(name))');
        $this->addSql('COMMENT ON COLUMN scheduled_jobs.next_run_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN scheduled_jobs.last_run_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN scheduled_jobs.updated_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE scheduled_job_runs (id BIGSERIAL NOT NULL, job VARCHAR(80) NOT NULL, started_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, finished_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, status VARCHAR(10) NOT NULL, run_trigger VARCHAR(10) NOT NULL, message_key VARCHAR(120) DEFAULT NULL, message_params JSON NOT NULL, error TEXT DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_scheduled_job_runs_job ON scheduled_job_runs (job, started_at)');
        $this->addSql('COMMENT ON COLUMN scheduled_job_runs.started_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN scheduled_job_runs.finished_at IS \'(DC2Type:datetime_immutable)\'');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE scheduled_job_runs');
        $this->addSql('DROP TABLE scheduled_jobs');
    }
}
