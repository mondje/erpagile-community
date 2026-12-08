<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Pays (ISO 3166-1) et devise (ISO 4217) de la société : ils désignent son
 * pack pays. Les sociétés existantes ont été créées avec le plan, les taxes
 * et la paie ivoiriens : elles reçoivent la Côte d'Ivoire et le franc CFA.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261003090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'companies : country_code et currency (packs pays)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE companies ADD country_code VARCHAR(2) DEFAULT NULL');
        $this->addSql('ALTER TABLE companies ADD currency VARCHAR(3) DEFAULT NULL');
        $this->addSql("UPDATE companies SET country_code = 'CI' WHERE country_code IS NULL");
        $this->addSql("UPDATE companies SET currency = 'XOF' WHERE currency IS NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE companies DROP country_code');
        $this->addSql('ALTER TABLE companies DROP currency');
    }
}
