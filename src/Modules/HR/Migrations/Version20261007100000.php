<?php

declare(strict_types=1);

namespace App\Modules\HR\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Photo d'identité des employés (fiche, cartes, organigramme).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261007100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'hr_employees.photo.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE hr_employees ADD photo VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE hr_employees DROP photo');
    }
}
