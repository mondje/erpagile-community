<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Licences: free trials granted by the Marketplace and short-lived tokens renewed online.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261210120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Licences : essais du Marketplace et validité des jetons.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE module_licenses ADD is_trial BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE module_licenses ADD valid_until DATE DEFAULT NULL');
        $this->addSql('COMMENT ON COLUMN module_licenses.valid_until IS \'(DC2Type:date_immutable)\'');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE module_licenses DROP is_trial');
        $this->addSql('ALTER TABLE module_licenses DROP valid_until');
    }
}
