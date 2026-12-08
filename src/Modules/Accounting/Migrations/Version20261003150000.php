<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Facture : document d'origine (commande client facturée).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261003150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'acc_invoices : document d\'origine.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE acc_invoices ADD origin VARCHAR(64) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_acc_invoice_origin ON acc_invoices (origin)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_acc_invoice_origin');
        $this->addSql('ALTER TABLE acc_invoices DROP origin');
    }
}
