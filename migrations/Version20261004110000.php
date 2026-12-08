<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Logo de la société, imprimé en tête des documents.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261004110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'companies : logo.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE companies ADD logo VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE companies DROP logo');
    }
}
