<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Public API and webhooks: API keys, webhooks of a company and their deliveries.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261211090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'API publique : clés d\'API, webhooks et leurs envois.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE api_keys (id UUID NOT NULL, user_id UUID NOT NULL, created_by_id UUID DEFAULT NULL, name VARCHAR(120) NOT NULL, hint VARCHAR(16) NOT NULL, token_hash VARCHAR(64) NOT NULL, read_only BOOLEAN DEFAULT false NOT NULL, expires_at DATE DEFAULT NULL, last_used_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, revoked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_9579321FA76ED395 ON api_keys (user_id)');
        $this->addSql('CREATE INDEX IDX_9579321FB03A8386 ON api_keys (created_by_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_api_keys_hash ON api_keys (token_hash)');
        $this->addSql('COMMENT ON COLUMN api_keys.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN api_keys.user_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN api_keys.created_by_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN api_keys.expires_at IS \'(DC2Type:date_immutable)\'');
        $this->addSql('COMMENT ON COLUMN api_keys.last_used_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN api_keys.revoked_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN api_keys.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE webhooks (id UUID NOT NULL, company_id UUID NOT NULL, created_by_id UUID DEFAULT NULL, name VARCHAR(120) NOT NULL, url VARCHAR(500) NOT NULL, events JSON NOT NULL, secret TEXT NOT NULL, enabled BOOLEAN DEFAULT true NOT NULL, failure_count INT DEFAULT 0 NOT NULL, last_delivery_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_998C4FDD979B1AD6 ON webhooks (company_id)');
        $this->addSql('CREATE INDEX IDX_998C4FDDB03A8386 ON webhooks (created_by_id)');
        $this->addSql('COMMENT ON COLUMN webhooks.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN webhooks.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN webhooks.created_by_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN webhooks.last_delivery_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN webhooks.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE webhook_deliveries (id UUID NOT NULL, webhook_id UUID NOT NULL, event VARCHAR(120) NOT NULL, payload JSON NOT NULL, status VARCHAR(12) NOT NULL, attempts INT DEFAULT 0 NOT NULL, next_attempt_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, response_code INT DEFAULT NULL, error VARCHAR(500) DEFAULT NULL, delivered_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_3681F32D5C9BA60B ON webhook_deliveries (webhook_id)');
        $this->addSql('CREATE INDEX idx_webhook_deliveries_due ON webhook_deliveries (status, next_attempt_at)');
        $this->addSql('CREATE INDEX idx_webhook_deliveries_webhook ON webhook_deliveries (webhook_id, created_at)');
        $this->addSql('COMMENT ON COLUMN webhook_deliveries.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN webhook_deliveries.webhook_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN webhook_deliveries.next_attempt_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN webhook_deliveries.delivered_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN webhook_deliveries.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('ALTER TABLE api_keys ADD CONSTRAINT FK_9579321FA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE api_keys ADD CONSTRAINT FK_9579321FB03A8386 FOREIGN KEY (created_by_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE webhooks ADD CONSTRAINT FK_998C4FDD979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE webhooks ADD CONSTRAINT FK_998C4FDDB03A8386 FOREIGN KEY (created_by_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE webhook_deliveries ADD CONSTRAINT FK_3681F32D5C9BA60B FOREIGN KEY (webhook_id) REFERENCES webhooks (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE webhook_deliveries');
        $this->addSql('DROP TABLE webhooks');
        $this->addSql('DROP TABLE api_keys');
    }
}
