<?php

declare(strict_types=1);

namespace App\Modules\CRM\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260825020000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add product catalog tables: product_categories and products';
    }

    public function up(Schema $schema): void
    {
        // up() automatically wrapped in transaction

        // Create product_categories table
        $productCategoriesTable = $schema->createTable('crm_product_categories');
        $productCategoriesTable->addColumn('id', 'guid', ['notnull' => false]);
        $productCategoriesTable->addColumn('name', 'string', ['length' => 255, 'notnull' => false]);
        $productCategoriesTable->addColumn('description', 'text', ['notnull' => true]);
        $productCategoriesTable->addColumn('company_id', 'guid', ['notnull' => false]);
        $productCategoriesTable->addColumn('created_by', 'guid', ['notnull' => false]);
        $productCategoriesTable->addColumn('updated_by', 'guid', ['notnull' => false]);
        $productCategoriesTable->addColumn('created_at', 'datetime_immutable', ['notnull' => true]);
        $productCategoriesTable->addColumn('updated_at', 'datetime_immutable', ['notnull' => true]);
        $productCategoriesTable->setPrimaryKey(['id']);
        $productCategoriesTable->addUniqueIndex(['name', 'company_id'], 'UNIQ_PRODUCT_CATEGORY_NAME_COMPANY');
        $productCategoriesTable->addForeignKeyConstraint($schema->getTable('companies'), ['company_id'], ['id'], ['onDelete' => 'CASCADE']);
        $productCategoriesTable->addForeignKeyConstraint($schema->getTable('users'), ['created_by'], ['id']);
        $productCategoriesTable->addForeignKeyConstraint($schema->getTable('users'), ['updated_by'], ['id']);

        // Create products table
        $productsTable = $schema->createTable('crm_products');
        $productsTable->addColumn('id', 'guid', ['notnull' => false]);
        $productsTable->addColumn('name', 'string', ['length' => 255, 'notnull' => false]);
        $productsTable->addColumn('description', 'text', ['notnull' => true]);
        $productsTable->addColumn('sku', 'string', ['length' => 100, 'notnull' => false]);
        $productsTable->addColumn('barcode', 'string', ['length' => 255, 'notnull' => true]);
        $productsTable->addColumn('price', 'decimal', ['precision' => 10, 'scale' => 2, 'notnull' => false]);
        $productsTable->addColumn('currency', 'string', ['length' => 3, 'notnull' => false]);
        $productsTable->addColumn('category_id', 'guid', ['notnull' => true]);
        $productsTable->addColumn('company_id', 'guid', ['notnull' => false]);
        $productsTable->addColumn('created_by', 'guid', ['notnull' => false]);
        $productsTable->addColumn('updated_by', 'guid', ['notnull' => false]);
        $productsTable->addColumn('created_at', 'datetime_immutable', ['notnull' => true]);
        $productsTable->addColumn('updated_at', 'datetime_immutable', ['notnull' => true]);
        $productsTable->setPrimaryKey(['id']);
        $productsTable->addUniqueIndex(['sku', 'company_id'], 'UNIQ_PRODUCT_SKU_COMPANY');
        $productsTable->addForeignKeyConstraint($schema->getTable('crm_product_categories'), ['category_id'], ['id'], ['onDelete' => 'SET NULL']);
        $productsTable->addForeignKeyConstraint($schema->getTable('companies'), ['company_id'], ['id'], ['onDelete' => 'CASCADE']);
        $productsTable->addForeignKeyConstraint($schema->getTable('users'), ['created_by'], ['id']);
        $productsTable->addForeignKeyConstraint($schema->getTable('users'), ['updated_by'], ['id']);
    }

    public function down(Schema $schema): void
    {
        // down() automatically wrapped in transaction

        // Drop tables in reverse order to avoid foreign key constraints
        $schema->dropTable('crm_products');
        $schema->dropTable('crm_product_categories');
    }
}
