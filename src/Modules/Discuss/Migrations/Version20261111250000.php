<?php

declare(strict_types=1);

namespace App\Modules\Discuss\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Discussion 1.1.0 : épinglés, favoris, sondages, transfert, présence.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261111250000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Discussion 1.1.0 : épinglés, favoris, sondages, transfert, présence';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE dsc_stars (id UUID NOT NULL, user_id UUID NOT NULL, message_id UUID NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_45E0891EA76ED395 ON dsc_stars (user_id)');
        $this->addSql('CREATE INDEX IDX_45E0891E537A1329 ON dsc_stars (message_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_dsc_star ON dsc_stars (user_id, message_id)');
        $this->addSql('COMMENT ON COLUMN dsc_stars.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_stars.user_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_stars.message_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_stars.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE dsc_presence (user_id UUID NOT NULL, last_seen_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, dnd_until TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(user_id))');
        $this->addSql('COMMENT ON COLUMN dsc_presence.user_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_presence.last_seen_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN dsc_presence.dnd_until IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE dsc_poll_votes (id UUID NOT NULL, poll_id UUID NOT NULL, user_id UUID NOT NULL, option_index SMALLINT NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_23CE91DD3C947C0F ON dsc_poll_votes (poll_id)');
        $this->addSql('CREATE INDEX IDX_23CE91DDA76ED395 ON dsc_poll_votes (user_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_dsc_poll_vote ON dsc_poll_votes (poll_id, user_id, option_index)');
        $this->addSql('COMMENT ON COLUMN dsc_poll_votes.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_poll_votes.poll_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_poll_votes.user_id IS \'(DC2Type:uuid)\'');
        $this->addSql('CREATE TABLE dsc_polls (id UUID NOT NULL, message_id UUID NOT NULL, options JSON NOT NULL, multiple BOOLEAN NOT NULL, closed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_59C18FDC537A1329 ON dsc_polls (message_id)');
        $this->addSql('COMMENT ON COLUMN dsc_polls.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_polls.message_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_polls.closed_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('ALTER TABLE dsc_stars ADD CONSTRAINT FK_45E0891EA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE dsc_stars ADD CONSTRAINT FK_45E0891E537A1329 FOREIGN KEY (message_id) REFERENCES dsc_messages (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE dsc_presence ADD CONSTRAINT FK_AC2F8CF2A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE dsc_poll_votes ADD CONSTRAINT FK_23CE91DD3C947C0F FOREIGN KEY (poll_id) REFERENCES dsc_polls (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE dsc_poll_votes ADD CONSTRAINT FK_23CE91DDA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE dsc_polls ADD CONSTRAINT FK_59C18FDC537A1329 FOREIGN KEY (message_id) REFERENCES dsc_messages (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE dsc_messages ADD pinned_by_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE dsc_messages ADD pinned_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE dsc_messages ADD forwarded_from VARCHAR(200) DEFAULT NULL');
        $this->addSql('COMMENT ON COLUMN dsc_messages.pinned_by_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_messages.pinned_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('ALTER TABLE dsc_messages ADD CONSTRAINT FK_1E5A55C159662AC1 FOREIGN KEY (pinned_by_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX IDX_1E5A55C159662AC1 ON dsc_messages (pinned_by_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE dsc_poll_votes');
        $this->addSql('DROP TABLE dsc_polls');
        $this->addSql('DROP TABLE dsc_stars');
        $this->addSql('DROP TABLE dsc_presence');
        $this->addSql('ALTER TABLE dsc_messages DROP CONSTRAINT FK_1E5A55C159662AC1');
        $this->addSql('ALTER TABLE dsc_messages DROP pinned_by_id, DROP pinned_at, DROP forwarded_from');
    }
}
