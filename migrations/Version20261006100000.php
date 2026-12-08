<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Licences des modules sur abonnement : réglages de l'instance (identifiant
 * unique, date la plus récente vue) et licence en cours de chaque module.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261006100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'instance_settings, module_licenses.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE instance_settings (setting_key VARCHAR(64) NOT NULL, setting_value TEXT NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(setting_key))');
        $this->addSql('CREATE TABLE module_licenses (id UUID NOT NULL, module_code VARCHAR(40) NOT NULL, license_id VARCHAR(64) NOT NULL, customer VARCHAR(255) DEFAULT NULL, issued_at DATE NOT NULL, expires_at DATE NOT NULL, grace_days INT NOT NULL, token TEXT NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_module_licenses_module ON module_licenses (module_code)');
        $this->addSql("COMMENT ON COLUMN module_licenses.id IS '(DC2Type:uuid)'");
        $this->addSql("COMMENT ON COLUMN module_licenses.issued_at IS '(DC2Type:date_immutable)'");
        $this->addSql("COMMENT ON COLUMN module_licenses.expires_at IS '(DC2Type:date_immutable)'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE module_licenses');
        $this->addSql('DROP TABLE instance_settings');
    }
}
