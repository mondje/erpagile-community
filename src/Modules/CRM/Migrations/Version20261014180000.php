<?php

declare(strict_types=1);

namespace App\Modules\CRM\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Opportunité : devise et date de signature attendue. Le formulaire les
 * demandait mais l'entité ne les avait pas : la saisie était perdue.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261014180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'crm_opportunities : currency, expected_closing_date.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crm_opportunities ADD COLUMN IF NOT EXISTS currency VARCHAR(3) DEFAULT NULL');
        $this->addSql('ALTER TABLE crm_opportunities ADD COLUMN IF NOT EXISTS expected_closing_date DATE DEFAULT NULL');
        $this->addSql("COMMENT ON COLUMN crm_opportunities.expected_closing_date IS '(DC2Type:date_immutable)'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crm_opportunities DROP COLUMN expected_closing_date');
        $this->addSql('ALTER TABLE crm_opportunities DROP COLUMN currency');
    }
}
