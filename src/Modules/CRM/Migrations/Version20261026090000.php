<?php

declare(strict_types=1);

namespace App\Modules\CRM\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Article : TVA propre, unité de vente, vente au poids et code PLU de la
 * balance, demandés par la vente au détail (module Point de vente).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261026090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'crm_products : tax_rate, unit, weighed, plu.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crm_products ADD COLUMN IF NOT EXISTS tax_rate NUMERIC(5, 2) DEFAULT NULL');
        $this->addSql("COMMENT ON COLUMN crm_products.tax_rate IS '(DC2Type:numeric_float)'");
        $this->addSql("ALTER TABLE crm_products ADD COLUMN IF NOT EXISTS unit VARCHAR(20) DEFAULT 'unit' NOT NULL");
        $this->addSql('ALTER TABLE crm_products ADD COLUMN IF NOT EXISTS weighed BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE crm_products ADD COLUMN IF NOT EXISTS plu VARCHAR(10) DEFAULT NULL');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_product_barcode ON crm_products (barcode)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS idx_product_barcode');
        $this->addSql('ALTER TABLE crm_products DROP COLUMN plu');
        $this->addSql('ALTER TABLE crm_products DROP COLUMN weighed');
        $this->addSql('ALTER TABLE crm_products DROP COLUMN unit');
        $this->addSql('ALTER TABLE crm_products DROP COLUMN tax_rate');
    }
}
