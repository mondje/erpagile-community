<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Fil d'activité des fiches : notes internes, pièces jointes, activités planifiées.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261111120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Fil d\'activité des fiches (notes, pièces jointes, activités).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE record_messages (id UUID NOT NULL, author_id UUID DEFAULT NULL, resource_key VARCHAR(80) NOT NULL, record_id VARCHAR(36) NOT NULL, body TEXT DEFAULT NULL, mentions JSON NOT NULL, edited_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_F501CC17F675F31B ON record_messages (author_id)');
        $this->addSql('CREATE INDEX idx_record_messages_record ON record_messages (record_id)');
        $this->addSql('COMMENT ON COLUMN record_messages.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN record_messages.author_id IS \'(DC2Type:uuid)\'');
        $this->addSql('CREATE TABLE record_attachments (id UUID NOT NULL, message_id UUID NOT NULL, name VARCHAR(200) NOT NULL, mime_type VARCHAR(120) NOT NULL, size INT NOT NULL, path VARCHAR(120) NOT NULL, image BOOLEAN DEFAULT false NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_8D347D68537A1329 ON record_attachments (message_id)');
        $this->addSql('COMMENT ON COLUMN record_attachments.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN record_attachments.message_id IS \'(DC2Type:uuid)\'');
        $this->addSql('CREATE TABLE record_activities (id UUID NOT NULL, company_id UUID DEFAULT NULL, assigned_to_id UUID DEFAULT NULL, done_by_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, resource_key VARCHAR(80) NOT NULL, record_id VARCHAR(36) NOT NULL, record_label VARCHAR(255) DEFAULT NULL, kind VARCHAR(20) NOT NULL, summary VARCHAR(200) NOT NULL, note TEXT DEFAULT NULL, due_date DATE NOT NULL, done_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, feedback TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_FFB49B14979B1AD6 ON record_activities (company_id)');
        $this->addSql('CREATE INDEX IDX_FFB49B14F4BD7827 ON record_activities (assigned_to_id)');
        $this->addSql('CREATE INDEX IDX_FFB49B1435AE3EF9 ON record_activities (done_by_id)');
        $this->addSql('CREATE INDEX IDX_FFB49B14DE12AB56 ON record_activities (created_by)');
        $this->addSql('CREATE INDEX IDX_FFB49B1416FE72E1 ON record_activities (updated_by)');
        $this->addSql('CREATE INDEX idx_record_activities_record ON record_activities (record_id)');
        $this->addSql('CREATE INDEX idx_record_activities_assignee ON record_activities (assigned_to_id, done_at, due_date)');
        $this->addSql('COMMENT ON COLUMN record_activities.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN record_activities.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN record_activities.assigned_to_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN record_activities.done_by_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN record_activities.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN record_activities.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('ALTER TABLE record_messages ADD CONSTRAINT FK_F501CC17F675F31B FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE record_attachments ADD CONSTRAINT FK_8D347D68537A1329 FOREIGN KEY (message_id) REFERENCES record_messages (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE record_activities ADD CONSTRAINT FK_FFB49B14979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE record_activities ADD CONSTRAINT FK_FFB49B14F4BD7827 FOREIGN KEY (assigned_to_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE record_activities ADD CONSTRAINT FK_FFB49B1435AE3EF9 FOREIGN KEY (done_by_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE record_activities ADD CONSTRAINT FK_FFB49B14DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE record_activities ADD CONSTRAINT FK_FFB49B1416FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE record_attachments');
        $this->addSql('DROP TABLE record_messages');
        $this->addSql('DROP TABLE record_activities');
    }
}
