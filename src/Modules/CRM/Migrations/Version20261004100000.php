<?php

declare(strict_types=1);

namespace App\Modules\CRM\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Titre d'opportunité unique par société, et non plus sur toute l'instance :
 * une seconde société ne pouvait pas reprendre l'intitulé d'une affaire.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261004100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'crm_opportunities : titre unique par société.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS uniq_crm_opportunities_title');
        $this->addSql('CREATE UNIQUE INDEX uniq_crm_opportunities_title_company ON crm_opportunities (title, company_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_crm_opportunities_title_company');
        $this->addSql('CREATE UNIQUE INDEX uniq_crm_opportunities_title ON crm_opportunities (title)');
    }
}
