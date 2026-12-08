<?php

declare(strict_types=1);

namespace App\Modules\CRM\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * CRM 1.4.1 : identifiant fiscal des clients.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261115200100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'CRM 1.4.1 : identifiant fiscal des clients.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crm_customers ADD tax_id VARCHAR(50) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crm_customers DROP tax_id');
    }
}
