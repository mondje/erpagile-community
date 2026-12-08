<?php

declare(strict_types=1);

namespace App\Modules\Discuss\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Module Discussion : conversations, membres, messages, pièces jointes,
 * réactions (tables dsc_*).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261110150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Discussion : tables dsc_*.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE dsc_channels (id UUID NOT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, name VARCHAR(80) DEFAULT NULL, description VARCHAR(255) DEFAULT NULL, kind VARCHAR(20) NOT NULL, direct_key VARCHAR(255) DEFAULT NULL, archived BOOLEAN NOT NULL, last_message_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_364CA9E198305898 ON dsc_channels (direct_key)');
        $this->addSql('CREATE INDEX IDX_364CA9E1DE12AB56 ON dsc_channels (created_by)');
        $this->addSql('CREATE INDEX IDX_364CA9E116FE72E1 ON dsc_channels (updated_by)');
        $this->addSql('CREATE INDEX idx_dsc_channel_last ON dsc_channels (last_message_at)');
        $this->addSql('COMMENT ON COLUMN dsc_channels.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_channels.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_channels.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_channels.last_message_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE dsc_reactions (id UUID NOT NULL, message_id UUID NOT NULL, user_id UUID NOT NULL, emoji VARCHAR(32) NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_CDB9E3AF537A1329 ON dsc_reactions (message_id)');
        $this->addSql('CREATE INDEX IDX_CDB9E3AFA76ED395 ON dsc_reactions (user_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_dsc_reaction ON dsc_reactions (message_id, user_id, emoji)');
        $this->addSql('COMMENT ON COLUMN dsc_reactions.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_reactions.message_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_reactions.user_id IS \'(DC2Type:uuid)\'');
        $this->addSql('CREATE TABLE dsc_members (id UUID NOT NULL, channel_id UUID NOT NULL, user_id UUID NOT NULL, role VARCHAR(20) NOT NULL, last_read_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, last_read_message_id UUID DEFAULT NULL, muted BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_A7D03B4772F5A1AA ON dsc_members (channel_id)');
        $this->addSql('CREATE INDEX IDX_A7D03B47A76ED395 ON dsc_members (user_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_dsc_member ON dsc_members (channel_id, user_id)');
        $this->addSql('COMMENT ON COLUMN dsc_members.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_members.channel_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_members.user_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_members.last_read_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN dsc_members.last_read_message_id IS \'(DC2Type:uuid)\'');
        $this->addSql('CREATE TABLE dsc_attachments (id UUID NOT NULL, message_id UUID NOT NULL, kind VARCHAR(20) NOT NULL, name VARCHAR(255) NOT NULL, mime_type VARCHAR(120) NOT NULL, size INT NOT NULL, path VARCHAR(255) NOT NULL, duration INT DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_580A8D2E537A1329 ON dsc_attachments (message_id)');
        $this->addSql('COMMENT ON COLUMN dsc_attachments.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_attachments.message_id IS \'(DC2Type:uuid)\'');
        $this->addSql('CREATE TABLE dsc_messages (id UUID NOT NULL, channel_id UUID NOT NULL, author_id UUID DEFAULT NULL, parent_id UUID DEFAULT NULL, kind VARCHAR(20) NOT NULL, body TEXT DEFAULT NULL, mentions JSON NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, change_mark BIGINT NOT NULL, edited_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, deleted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_1E5A55C172F5A1AA ON dsc_messages (channel_id)');
        $this->addSql('CREATE INDEX IDX_1E5A55C1F675F31B ON dsc_messages (author_id)');
        $this->addSql('CREATE INDEX IDX_1E5A55C1727ACA70 ON dsc_messages (parent_id)');
        $this->addSql('CREATE INDEX idx_dsc_message_channel_change ON dsc_messages (channel_id, change_mark)');
        $this->addSql('CREATE INDEX idx_dsc_message_channel_created ON dsc_messages (channel_id, created_at)');
        $this->addSql('COMMENT ON COLUMN dsc_messages.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_messages.channel_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_messages.author_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_messages.parent_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN dsc_messages.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN dsc_messages.edited_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN dsc_messages.deleted_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('ALTER TABLE dsc_channels ADD CONSTRAINT FK_364CA9E1DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE dsc_channels ADD CONSTRAINT FK_364CA9E116FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE dsc_reactions ADD CONSTRAINT FK_CDB9E3AF537A1329 FOREIGN KEY (message_id) REFERENCES dsc_messages (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE dsc_reactions ADD CONSTRAINT FK_CDB9E3AFA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE dsc_members ADD CONSTRAINT FK_A7D03B4772F5A1AA FOREIGN KEY (channel_id) REFERENCES dsc_channels (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE dsc_members ADD CONSTRAINT FK_A7D03B47A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE dsc_attachments ADD CONSTRAINT FK_580A8D2E537A1329 FOREIGN KEY (message_id) REFERENCES dsc_messages (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE dsc_messages ADD CONSTRAINT FK_1E5A55C172F5A1AA FOREIGN KEY (channel_id) REFERENCES dsc_channels (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE dsc_messages ADD CONSTRAINT FK_1E5A55C1F675F31B FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE dsc_messages ADD CONSTRAINT FK_1E5A55C1727ACA70 FOREIGN KEY (parent_id) REFERENCES dsc_messages (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS dsc_reactions CASCADE');
        $this->addSql('DROP TABLE IF EXISTS dsc_attachments CASCADE');
        $this->addSql('DROP TABLE IF EXISTS dsc_messages CASCADE');
        $this->addSql('DROP TABLE IF EXISTS dsc_members CASCADE');
        $this->addSql('DROP TABLE IF EXISTS dsc_channels CASCADE');
    }
}
