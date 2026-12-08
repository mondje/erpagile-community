<?php

declare(strict_types=1);

namespace App\Modules\Agenda\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Module Agenda : événements et participants (tables agd_*).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261111150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Agenda : tables agd_*.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE agd_events (id UUID NOT NULL, organizer_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, title VARCHAR(160) NOT NULL, description TEXT DEFAULT NULL, location VARCHAR(200) DEFAULT NULL, video_url VARCHAR(255) DEFAULT NULL, starts_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, ends_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, all_day BOOLEAN NOT NULL, timezone VARCHAR(64) NOT NULL, privacy VARCHAR(20) NOT NULL, recurrence VARCHAR(20) NOT NULL, recurrence_interval SMALLINT NOT NULL, recurrence_until DATE DEFAULT NULL, exceptions JSON NOT NULL, record_key VARCHAR(80) DEFAULT NULL, record_id VARCHAR(36) DEFAULT NULL, record_label VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_86D42AA3876C4DDA ON agd_events (organizer_id)');
        $this->addSql('CREATE INDEX IDX_86D42AA3DE12AB56 ON agd_events (created_by)');
        $this->addSql('CREATE INDEX IDX_86D42AA316FE72E1 ON agd_events (updated_by)');
        $this->addSql('CREATE INDEX idx_agd_event_period ON agd_events (starts_at, ends_at)');
        $this->addSql('COMMENT ON COLUMN agd_events.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN agd_events.organizer_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN agd_events.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN agd_events.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN agd_events.starts_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN agd_events.ends_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN agd_events.recurrence_until IS \'(DC2Type:date_immutable)\'');
        $this->addSql('CREATE TABLE agd_attendees (id UUID NOT NULL, event_id UUID NOT NULL, user_id UUID NOT NULL, status VARCHAR(20) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_609872A71F7E88B ON agd_attendees (event_id)');
        $this->addSql('CREATE INDEX IDX_609872AA76ED395 ON agd_attendees (user_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_agd_attendee ON agd_attendees (event_id, user_id)');
        $this->addSql('COMMENT ON COLUMN agd_attendees.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN agd_attendees.event_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN agd_attendees.user_id IS \'(DC2Type:uuid)\'');
        $this->addSql('ALTER TABLE agd_events ADD CONSTRAINT FK_86D42AA3876C4DDA FOREIGN KEY (organizer_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE agd_events ADD CONSTRAINT FK_86D42AA3DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE agd_events ADD CONSTRAINT FK_86D42AA316FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE agd_attendees ADD CONSTRAINT FK_609872A71F7E88B FOREIGN KEY (event_id) REFERENCES agd_events (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE agd_attendees ADD CONSTRAINT FK_609872AA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE agd_attendees');
        $this->addSql('DROP TABLE agd_events');
    }
}
