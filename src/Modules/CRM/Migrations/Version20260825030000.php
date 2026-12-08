<?php

declare(strict_types=1);

namespace App\Modules\CRM\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260825030000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add quote and sales order tables';
    }

    public function up(Schema $schema): void
    {
        // up() automatically wrapped in transaction

        // Create quotes table
        $quotesTable = $schema->createTable('crm_quotes');
        $quotesTable->addColumn('id', 'guid', ['notnull' => true]);
        $quotesTable->addColumn('quoteNumber', 'string', ['length' => 50, 'notnull' => true]);
        $quotesTable->addColumn('subject', 'string', ['length' => 255, 'notnull' => false]);
        $quotesTable->addColumn('description', 'text', ['notnull' => false]);
        $quotesTable->addColumn('status', 'string', ['length' => 20, 'notnull' => false]);
        $quotesTable->addColumn('issueDate', 'date_immutable', ['notnull' => false]);
        $quotesTable->addColumn('expiryDate', 'date_immutable', ['notnull' => false]);
        $quotesTable->addColumn('subtotal', 'decimal', ['precision' => 10, 'scale' => 2, 'notnull' => false]);
        $quotesTable->addColumn('taxRate', 'decimal', ['precision' => 5, 'scale' => 2, 'notnull' => false]);
        $quotesTable->addColumn('taxAmount', 'decimal', ['precision' => 10, 'scale' => 2, 'notnull' => false]);
        $quotesTable->addColumn('total', 'decimal', ['precision' => 10, 'scale' => 2, 'notnull' => false]);
        $quotesTable->addColumn('currency', 'string', ['length' => 3, 'notnull' => false]);
        $quotesTable->addColumn('contact_id', 'guid', ['notnull' => false]);
        $quotesTable->addColumn('customer_id', 'guid', ['notnull' => true]);
        $quotesTable->addColumn('company_id', 'guid', ['notnull' => false]);
        $quotesTable->addColumn('created_at', 'datetime_immutable', ['notnull' => true]);
        $quotesTable->addColumn('updated_at', 'datetime_immutable', ['notnull' => true]);
        $quotesTable->setPrimaryKey(['id']);
        $quotesTable->addUniqueIndex(['quoteNumber', 'company_id'], 'UNIQ_QUOTE_NUMBER_COMPANY');
        $quotesTable->addForeignKeyConstraint($schema->getTable('companies'), ['company_id'], ['id'], ['onDelete' => 'CASCADE']);
        $quotesTable->addForeignKeyConstraint($schema->getTable('crm_contacts'), ['contact_id'], ['id'], ['onDelete' => 'CASCADE']);
        $quotesTable->addForeignKeyConstraint($schema->getTable('crm_customers'), ['customer_id'], ['id'], ['onDelete' => 'SET NULL']);

        // Create quote_items table
        $quoteItemsTable = $schema->createTable('crm_quote_items');
        $quoteItemsTable->addColumn('id', 'guid', ['notnull' => true]);
        $quoteItemsTable->addColumn('description', 'string', ['length' => 255, 'notnull' => false]);
        $quoteItemsTable->addColumn('quantity', 'integer', ['notnull' => false, 'unsigned' => true]);
        $quoteItemsTable->addColumn('unitPrice', 'decimal', ['precision' => 10, 'scale' => 2, 'notnull' => false]);
        $quoteItemsTable->addColumn('discount', 'decimal', ['precision' => 10, 'scale' => 2, 'notnull' => false]);
        $quoteItemsTable->addColumn('taxAmount', 'decimal', ['precision' => 10, 'scale' => 2, 'notnull' => false]);
        $quoteItemsTable->addColumn('total', 'decimal', ['precision' => 10, 'scale' => 2, 'notnull' => false]);
        $quoteItemsTable->addColumn('currency', 'string', ['length' => 3, 'notnull' => false]);
        $quoteItemsTable->addColumn('product_id', 'guid', ['notnull' => false]);
        $quoteItemsTable->addColumn('quote_id', 'guid', ['notnull' => false]);
        $quoteItemsTable->addColumn('company_id', 'guid', ['notnull' => false]);
        $quoteItemsTable->addColumn('created_at', 'datetime_immutable', ['notnull' => true]);
        $quoteItemsTable->addColumn('updated_at', 'datetime_immutable', ['notnull' => true]);
        $quoteItemsTable->setPrimaryKey(['id']);
        $quoteItemsTable->addForeignKeyConstraint($schema->getTable('crm_quotes'), ['quote_id'], ['id'], ['onDelete' => 'CASCADE']);
        $quoteItemsTable->addForeignKeyConstraint($schema->getTable('crm_products'), ['product_id'], ['id'], ['onDelete' => 'SET NULL']);
        $quoteItemsTable->addForeignKeyConstraint($schema->getTable('companies'), ['company_id'], ['id'], ['onDelete' => 'CASCADE']);

        // Create sales_orders table
        $salesOrdersTable = $schema->createTable('crm_sales_orders');
        $salesOrdersTable->addColumn('id', 'guid', ['notnull' => true]);
        $salesOrdersTable->addColumn('orderNumber', 'string', ['length' => 50, 'notnull' => true]);
        $salesOrdersTable->addColumn('subject', 'string', ['length' => 255, 'notnull' => false]);
        $salesOrdersTable->addColumn('description', 'text', ['notnull' => false]);
        $salesOrdersTable->addColumn('status', 'string', ['length' => 20, 'notnull' => false]);
        $salesOrdersTable->addColumn('orderDate', 'date_immutable', ['notnull' => false]);
        $salesOrdersTable->addColumn('deliveryDate', 'date_immutable', ['notnull' => false]);
        $salesOrdersTable->addColumn('subtotal', 'decimal', ['precision' => 10, 'scale' => 2, 'notnull' => false]);
        $salesOrdersTable->addColumn('taxRate', 'decimal', ['precision' => 5, 'scale' => 2, 'notnull' => false]);
        $salesOrdersTable->addColumn('taxAmount', 'decimal', ['precision' => 10, 'scale' => 2, 'notnull' => false]);
        $salesOrdersTable->addColumn('total', 'decimal', ['precision' => 10, 'scale' => 2, 'notnull' => false]);
        $salesOrdersTable->addColumn('currency', 'string', ['length' => 3, 'notnull' => false]);
        $salesOrdersTable->addColumn('contact_id', 'guid', ['notnull' => false]);
        $salesOrdersTable->addColumn('customer_id', 'guid', ['notnull' => true]);
        $salesOrdersTable->addColumn('company_id', 'guid', ['notnull' => false]);
        $salesOrdersTable->addColumn('created_at', 'datetime_immutable', ['notnull' => true]);
        $salesOrdersTable->addColumn('updated_at', 'datetime_immutable', ['notnull' => true]);
        $salesOrdersTable->setPrimaryKey(['id']);
        $salesOrdersTable->addUniqueIndex(['orderNumber', 'company_id'], 'UNIQ_SALES_ORDER_NUMBER_COMPANY');
        $salesOrdersTable->addForeignKeyConstraint($schema->getTable('companies'), ['company_id'], ['id'], ['onDelete' => 'CASCADE']);
        $salesOrdersTable->addForeignKeyConstraint($schema->getTable('crm_contacts'), ['contact_id'], ['id'], ['onDelete' => 'CASCADE']);
        $salesOrdersTable->addForeignKeyConstraint($schema->getTable('crm_customers'), ['customer_id'], ['id'], ['onDelete' => 'SET NULL']);

        // Create sales_order_items table
        $salesOrderItemsTable = $schema->createTable('crm_sales_order_items');
        $salesOrderItemsTable->addColumn('id', 'guid', ['notnull' => true]);
        $salesOrderItemsTable->addColumn('description', 'string', ['length' => 255, 'notnull' => false]);
        $salesOrderItemsTable->addColumn('quantity', 'integer', ['notnull' => false, 'unsigned' => true]);
        $salesOrderItemsTable->addColumn('unitPrice', 'decimal', ['precision' => 10, 'scale' => 2, 'notnull' => false]);
        $salesOrderItemsTable->addColumn('discount', 'decimal', ['precision' => 10, 'scale' => 2, 'notnull' => false]);
        $salesOrderItemsTable->addColumn('taxAmount', 'decimal', ['precision' => 10, 'scale' => 2, 'notnull' => false]);
        $salesOrderItemsTable->addColumn('total', 'decimal', ['precision' => 10, 'scale' => 2, 'notnull' => false]);
        $salesOrderItemsTable->addColumn('currency', 'string', ['length' => 3, 'notnull' => false]);
        $salesOrderItemsTable->addColumn('product_id', 'guid', ['notnull' => false]);
        $salesOrderItemsTable->addColumn('salesOrder_id', 'guid', ['notnull' => false]);
        $salesOrderItemsTable->addColumn('company_id', 'guid', ['notnull' => false]);
        $salesOrderItemsTable->addColumn('created_at', 'datetime_immutable', ['notnull' => true]);
        $salesOrderItemsTable->addColumn('updated_at', 'datetime_immutable', ['notnull' => true]);
        $salesOrderItemsTable->setPrimaryKey(['id']);
        $salesOrderItemsTable->addForeignKeyConstraint($schema->getTable('crm_sales_orders'), ['salesOrder_id'], ['id'], ['onDelete' => 'CASCADE']);
        $salesOrderItemsTable->addForeignKeyConstraint($schema->getTable('crm_products'), ['product_id'], ['id'], ['onDelete' => 'SET NULL']);
        $salesOrderItemsTable->addForeignKeyConstraint($schema->getTable('companies'), ['company_id'], ['id'], ['onDelete' => 'CASCADE']);
    }

    public function down(Schema $schema): void
    {
        // down() automatically wrapped in transaction

        // Drop tables in reverse order to avoid foreign key constraints
        $schema->dropTable('crm_sales_order_items');
        $schema->dropTable('crm_sales_orders');
        $schema->dropTable('crm_quote_items');
        $schema->dropTable('crm_quotes');
    }
}
