<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Couleur et description des applications du lanceur, déclarées par les manifestes.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261001100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'module_apps : colonnes color et description';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE module_apps ADD color VARCHAR(20) DEFAULT NULL');
        $this->addSql('ALTER TABLE module_apps ADD description VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE module_apps DROP color');
        $this->addSql('ALTER TABLE module_apps DROP description');
    }
}
