<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Schéma du module Stock : entrepôts et mouvements de stock.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261001130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Schéma du module Stock : entrepôts et mouvements de stock.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE inv_warehouses (id UUID NOT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, name VARCHAR(150) NOT NULL, code VARCHAR(20) NOT NULL, address VARCHAR(255) DEFAULT NULL, city VARCHAR(100) DEFAULT NULL, manager VARCHAR(150) DEFAULT NULL, is_default BOOLEAN NOT NULL, active BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_6B777877DE12AB56 ON inv_warehouses (created_by)');
        $this->addSql('CREATE INDEX IDX_6B77787716FE72E1 ON inv_warehouses (updated_by)');
        $this->addSql('CREATE INDEX IDX_6B777877979B1AD6 ON inv_warehouses (company_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_inv_warehouse_code_company ON inv_warehouses (code, company_id)');
        $this->addSql('COMMENT ON COLUMN inv_warehouses.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN inv_warehouses.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN inv_warehouses.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN inv_warehouses.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('CREATE TABLE inv_stock_moves (id UUID NOT NULL, product_id UUID DEFAULT NULL, warehouse_id UUID DEFAULT NULL, destination_warehouse_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, reference VARCHAR(30) DEFAULT NULL, type VARCHAR(30) NOT NULL, quantity NUMERIC(14, 3) NOT NULL, unit_cost NUMERIC(15, 2) DEFAULT NULL, move_date DATE DEFAULT NULL, status VARCHAR(30) NOT NULL, origin VARCHAR(100) DEFAULT NULL, notes TEXT DEFAULT NULL, done_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_428F48C94584665A ON inv_stock_moves (product_id)');
        $this->addSql('CREATE INDEX IDX_428F48C95080ECDE ON inv_stock_moves (warehouse_id)');
        $this->addSql('CREATE INDEX IDX_428F48C9E1AE3711 ON inv_stock_moves (destination_warehouse_id)');
        $this->addSql('CREATE INDEX IDX_428F48C9DE12AB56 ON inv_stock_moves (created_by)');
        $this->addSql('CREATE INDEX IDX_428F48C916FE72E1 ON inv_stock_moves (updated_by)');
        $this->addSql('CREATE INDEX IDX_428F48C9979B1AD6 ON inv_stock_moves (company_id)');
        $this->addSql('CREATE INDEX idx_inv_move_status ON inv_stock_moves (status)');
        $this->addSql('CREATE INDEX idx_inv_move_date ON inv_stock_moves (move_date)');
        $this->addSql('CREATE UNIQUE INDEX uniq_inv_move_reference_company ON inv_stock_moves (reference, company_id)');
        $this->addSql('COMMENT ON COLUMN inv_stock_moves.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN inv_stock_moves.product_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN inv_stock_moves.warehouse_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN inv_stock_moves.destination_warehouse_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN inv_stock_moves.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN inv_stock_moves.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN inv_stock_moves.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN inv_stock_moves.quantity IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN inv_stock_moves.unit_cost IS \'(DC2Type:numeric_float)\'');
        $this->addSql('ALTER TABLE inv_warehouses ADD CONSTRAINT FK_6B777877DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE inv_warehouses ADD CONSTRAINT FK_6B77787716FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE inv_warehouses ADD CONSTRAINT FK_6B777877979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE inv_stock_moves ADD CONSTRAINT FK_428F48C94584665A FOREIGN KEY (product_id) REFERENCES crm_products (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE inv_stock_moves ADD CONSTRAINT FK_428F48C95080ECDE FOREIGN KEY (warehouse_id) REFERENCES inv_warehouses (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE inv_stock_moves ADD CONSTRAINT FK_428F48C9E1AE3711 FOREIGN KEY (destination_warehouse_id) REFERENCES inv_warehouses (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE inv_stock_moves ADD CONSTRAINT FK_428F48C9DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE inv_stock_moves ADD CONSTRAINT FK_428F48C916FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE inv_stock_moves ADD CONSTRAINT FK_428F48C9979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS inv_stock_moves CASCADE');
        $this->addSql('DROP TABLE IF EXISTS inv_warehouses CASCADE');
    }
}
