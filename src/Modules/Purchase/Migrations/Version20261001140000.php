<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Schéma du module Achats : fournisseurs, bons de commande et leurs lignes.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261001140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Schéma du module Achats : fournisseurs, bons de commande et leurs lignes.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE pur_orders (id UUID NOT NULL, supplier_id UUID DEFAULT NULL, warehouse_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, reference VARCHAR(30) DEFAULT NULL, order_date DATE DEFAULT NULL, expected_date DATE DEFAULT NULL, status VARCHAR(30) NOT NULL, currency VARCHAR(3) NOT NULL, supplier_reference VARCHAR(100) DEFAULT NULL, subtotal NUMERIC(15, 2) NOT NULL, tax_amount NUMERIC(15, 2) NOT NULL, total NUMERIC(15, 2) NOT NULL, notes TEXT DEFAULT NULL, received_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_C0F2388A2ADD6D8C ON pur_orders (supplier_id)');
        $this->addSql('CREATE INDEX IDX_C0F2388A5080ECDE ON pur_orders (warehouse_id)');
        $this->addSql('CREATE INDEX IDX_C0F2388ADE12AB56 ON pur_orders (created_by)');
        $this->addSql('CREATE INDEX IDX_C0F2388A16FE72E1 ON pur_orders (updated_by)');
        $this->addSql('CREATE INDEX IDX_C0F2388A979B1AD6 ON pur_orders (company_id)');
        $this->addSql('CREATE INDEX idx_pur_order_status ON pur_orders (status)');
        $this->addSql('CREATE UNIQUE INDEX uniq_pur_order_reference_company ON pur_orders (reference, company_id)');
        $this->addSql('COMMENT ON COLUMN pur_orders.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pur_orders.supplier_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pur_orders.warehouse_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pur_orders.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pur_orders.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pur_orders.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pur_orders.subtotal IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN pur_orders.tax_amount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN pur_orders.total IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE pur_order_lines (id UUID NOT NULL, order_id UUID DEFAULT NULL, product_id UUID DEFAULT NULL, description VARCHAR(255) NOT NULL, quantity NUMERIC(14, 3) NOT NULL, unit_price NUMERIC(15, 2) NOT NULL, tax_rate NUMERIC(5, 2) NOT NULL, received_quantity NUMERIC(14, 3) NOT NULL, position INT NOT NULL, subtotal NUMERIC(15, 2) NOT NULL, tax_amount NUMERIC(15, 2) NOT NULL, total NUMERIC(15, 2) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_8C1C41568D9F6D38 ON pur_order_lines (order_id)');
        $this->addSql('CREATE INDEX IDX_8C1C41564584665A ON pur_order_lines (product_id)');
        $this->addSql('COMMENT ON COLUMN pur_order_lines.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pur_order_lines.order_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pur_order_lines.product_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pur_order_lines.quantity IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN pur_order_lines.unit_price IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN pur_order_lines.tax_rate IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN pur_order_lines.received_quantity IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN pur_order_lines.subtotal IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN pur_order_lines.tax_amount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN pur_order_lines.total IS \'(DC2Type:numeric_float)\'');
        $this->addSql('CREATE TABLE pur_suppliers (id UUID NOT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, name VARCHAR(200) NOT NULL, contact_name VARCHAR(150) DEFAULT NULL, email VARCHAR(180) DEFAULT NULL, phone VARCHAR(30) DEFAULT NULL, website VARCHAR(255) DEFAULT NULL, address VARCHAR(255) DEFAULT NULL, city VARCHAR(100) DEFAULT NULL, country VARCHAR(100) DEFAULT NULL, tax_id VARCHAR(50) DEFAULT NULL, payment_term_days INT NOT NULL, currency VARCHAR(3) NOT NULL, active BOOLEAN NOT NULL, notes TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_AD1957E7DE12AB56 ON pur_suppliers (created_by)');
        $this->addSql('CREATE INDEX IDX_AD1957E716FE72E1 ON pur_suppliers (updated_by)');
        $this->addSql('CREATE INDEX IDX_AD1957E7979B1AD6 ON pur_suppliers (company_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_pur_supplier_name_company ON pur_suppliers (name, company_id)');
        $this->addSql('COMMENT ON COLUMN pur_suppliers.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pur_suppliers.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pur_suppliers.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN pur_suppliers.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('ALTER TABLE pur_orders ADD CONSTRAINT FK_C0F2388A2ADD6D8C FOREIGN KEY (supplier_id) REFERENCES pur_suppliers (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pur_orders ADD CONSTRAINT FK_C0F2388A5080ECDE FOREIGN KEY (warehouse_id) REFERENCES inv_warehouses (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pur_orders ADD CONSTRAINT FK_C0F2388ADE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pur_orders ADD CONSTRAINT FK_C0F2388A16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pur_orders ADD CONSTRAINT FK_C0F2388A979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pur_order_lines ADD CONSTRAINT FK_8C1C41568D9F6D38 FOREIGN KEY (order_id) REFERENCES pur_orders (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pur_order_lines ADD CONSTRAINT FK_8C1C41564584665A FOREIGN KEY (product_id) REFERENCES crm_products (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pur_suppliers ADD CONSTRAINT FK_AD1957E7DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pur_suppliers ADD CONSTRAINT FK_AD1957E716FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE pur_suppliers ADD CONSTRAINT FK_AD1957E7979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS pur_suppliers CASCADE');
        $this->addSql('DROP TABLE IF EXISTS pur_order_lines CASCADE');
        $this->addSql('DROP TABLE IF EXISTS pur_orders CASCADE');
    }
}
