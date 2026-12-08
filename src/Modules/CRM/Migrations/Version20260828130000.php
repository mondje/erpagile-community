<?php

declare(strict_types=1);

namespace App\Modules\CRM\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ajoute les colonnes d'audit created_by / updated_by à crm_quotes et
 * crm_sales_orders. Leurs entités utilisent BlamableEntity comme les onze autres
 * tables CRM, mais leur migration d'origine avait omis ces colonnes : toute
 * lecture partait en erreur SQL "column t0.created_by does not exist".
 */
final class Version20260828130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add blamable audit columns to crm_quotes and crm_sales_orders';
    }

    public function up(Schema $schema): void
    {
        foreach (['crm_quotes', 'crm_sales_orders', 'crm_quote_items', 'crm_sales_order_items'] as $table) {
            $this->addSql(sprintf('ALTER TABLE %s ADD created_by UUID DEFAULT NULL', $table));
            $this->addSql(sprintf('ALTER TABLE %s ADD updated_by UUID DEFAULT NULL', $table));
            $this->addSql(sprintf('CREATE INDEX idx_%s_created_by ON %s (created_by)', $table, $table));
            $this->addSql(sprintf('CREATE INDEX idx_%s_updated_by ON %s (updated_by)', $table, $table));
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['crm_quotes', 'crm_sales_orders', 'crm_quote_items', 'crm_sales_order_items'] as $table) {
            $this->addSql(sprintf('DROP INDEX idx_%s_created_by', $table));
            $this->addSql(sprintf('DROP INDEX idx_%s_updated_by', $table));
            $this->addSql(sprintf('ALTER TABLE %s DROP created_by', $table));
            $this->addSql(sprintf('ALTER TABLE %s DROP updated_by', $table));
        }
    }
}
