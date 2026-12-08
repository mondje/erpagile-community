<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Inventaires physiques (comptage d'un entrepôt, ajustements à la validation).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261031120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Inventaires physiques.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE inv_stock_counts (id UUID NOT NULL, warehouse_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, reference VARCHAR(30) DEFAULT NULL, count_date DATE DEFAULT NULL, status VARCHAR(20) NOT NULL, notes TEXT DEFAULT NULL, validated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, gap_value NUMERIC(15, 2) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_925F8DEF5080ECDE ON inv_stock_counts (warehouse_id)');
        $this->addSql('CREATE INDEX IDX_925F8DEFDE12AB56 ON inv_stock_counts (created_by)');
        $this->addSql('CREATE INDEX IDX_925F8DEF16FE72E1 ON inv_stock_counts (updated_by)');
        $this->addSql('CREATE INDEX IDX_925F8DEF979B1AD6 ON inv_stock_counts (company_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_inv_count_reference_company ON inv_stock_counts (reference, company_id)');
        $this->addSql('COMMENT ON COLUMN inv_stock_counts.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN inv_stock_counts.warehouse_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN inv_stock_counts.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN inv_stock_counts.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN inv_stock_counts.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN inv_stock_counts.gap_value IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE inv_stock_count_lines (id UUID NOT NULL, count_id UUID DEFAULT NULL, product_id UUID DEFAULT NULL, expected NUMERIC(14, 3) NOT NULL, counted NUMERIC(14, 3) DEFAULT NULL, unit_cost NUMERIC(15, 2) NOT NULL, notes VARCHAR(255) DEFAULT NULL, position INT NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_AE4FF62646083A8A ON inv_stock_count_lines (count_id)');
        $this->addSql('CREATE INDEX IDX_AE4FF6264584665A ON inv_stock_count_lines (product_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_inv_count_line_product ON inv_stock_count_lines (count_id, product_id)');
        $this->addSql('COMMENT ON COLUMN inv_stock_count_lines.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN inv_stock_count_lines.count_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN inv_stock_count_lines.product_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN inv_stock_count_lines.expected IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN inv_stock_count_lines.counted IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN inv_stock_count_lines.unit_cost IS \'(DC2Type:numeric_float)\'');
        $this->addSql('ALTER TABLE inv_stock_counts ADD CONSTRAINT FK_925F8DEF5080ECDE FOREIGN KEY (warehouse_id) REFERENCES inv_warehouses (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE inv_stock_counts ADD CONSTRAINT FK_925F8DEFDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE inv_stock_counts ADD CONSTRAINT FK_925F8DEF16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE inv_stock_counts ADD CONSTRAINT FK_925F8DEF979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE inv_stock_count_lines ADD CONSTRAINT FK_AE4FF62646083A8A FOREIGN KEY (count_id) REFERENCES inv_stock_counts (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE inv_stock_count_lines ADD CONSTRAINT FK_AE4FF6264584665A FOREIGN KEY (product_id) REFERENCES crm_products (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE inv_stock_count_lines');
        $this->addSql('DROP TABLE inv_stock_counts');
    }
}
