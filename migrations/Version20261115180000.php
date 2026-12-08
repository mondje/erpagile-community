<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Double authentification (TOTP) des comptes : secret chiffré, date d'activation, codes de secours.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261115180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Double authentification (TOTP) des comptes.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD totp_secret VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE users ADD totp_enabled_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE users ADD totp_recovery_codes JSON DEFAULT NULL');
        $this->addSql('COMMENT ON COLUMN users.totp_enabled_at IS \'(DC2Type:datetime_immutable)\'');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP totp_secret');
        $this->addSql('ALTER TABLE users DROP totp_enabled_at');
        $this->addSql('ALTER TABLE users DROP totp_recovery_codes');
    }
}
