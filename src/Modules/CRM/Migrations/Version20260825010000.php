<?php

declare(strict_types=1);

namespace App\Modules\CRM\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260825010000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add marketing automation tables: email_templates, campaigns, and campaign_contacts';
    }

    public function up(Schema $schema): void
    {
        // up() automatically wrapped in transaction

        // Create email_templates table
        $emailTemplatesTable = $schema->createTable('crm_email_templates');
        $emailTemplatesTable->addColumn('id', 'guid', ['notnull' => false]);
        $emailTemplatesTable->addColumn('name', 'string', ['length' => 255, 'notnull' => false]);
        $emailTemplatesTable->addColumn('subject', 'string', ['length' => 255, 'notnull' => false]);
        $emailTemplatesTable->addColumn('body', 'text', ['notnull' => false]);
        $emailTemplatesTable->addColumn('company_id', 'guid', ['notnull' => false]);
        $emailTemplatesTable->addColumn('created_by', 'guid', ['notnull' => false]);
        $emailTemplatesTable->addColumn('updated_by', 'guid', ['notnull' => false]);
        $emailTemplatesTable->addColumn('created_at', 'datetime_immutable', ['notnull' => true]);
        $emailTemplatesTable->addColumn('updated_at', 'datetime_immutable', ['notnull' => true]);
        $emailTemplatesTable->setPrimaryKey(['id']);
        $emailTemplatesTable->addUniqueIndex(['name'], 'UNIQ_8D93D6495E237E06');
        $emailTemplatesTable->addForeignKeyConstraint($schema->getTable('companies'), ['company_id'], ['id'], ['onDelete' => 'CASCADE']);
        $emailTemplatesTable->addForeignKeyConstraint($schema->getTable('users'), ['created_by'], ['id']);
        $emailTemplatesTable->addForeignKeyConstraint($schema->getTable('users'), ['updated_by'], ['id']);

        // Create campaigns table
        $campaignsTable = $schema->createTable('crm_campaigns');
        $campaignsTable->addColumn('id', 'guid', ['notnull' => false]);
        $campaignsTable->addColumn('name', 'string', ['length' => 255, 'notnull' => false]);
        $campaignsTable->addColumn('description', 'text', ['notnull' => true]);
        $campaignsTable->addColumn('start_date', 'datetime_immutable', ['notnull' => false]);
        $campaignsTable->addColumn('end_date', 'datetime_immutable', ['notnull' => true]);
        $campaignsTable->addColumn('status', 'string', ['length' => 50, 'notnull' => false]);
        $campaignsTable->addColumn('email_template_id', 'guid', ['notnull' => false]);
        $campaignsTable->addColumn('company_id', 'guid', ['notnull' => false]);
        $campaignsTable->addColumn('created_by', 'guid', ['notnull' => false]);
        $campaignsTable->addColumn('updated_by', 'guid', ['notnull' => false]);
        $campaignsTable->addColumn('created_at', 'datetime_immutable', ['notnull' => true]);
        $campaignsTable->addColumn('updated_at', 'datetime_immutable', ['notnull' => true]);
        $campaignsTable->setPrimaryKey(['id']);
        $campaignsTable->addUniqueIndex(['name'], 'UNIQ_B7FA89A05E237E06');
        $campaignsTable->addForeignKeyConstraint($schema->getTable('crm_email_templates'), ['email_template_id'], ['id'], ['onDelete' => 'CASCADE']);
        $campaignsTable->addForeignKeyConstraint($schema->getTable('companies'), ['company_id'], ['id'], ['onDelete' => 'CASCADE']);
        $campaignsTable->addForeignKeyConstraint($schema->getTable('users'), ['created_by'], ['id']);
        $campaignsTable->addForeignKeyConstraint($schema->getTable('users'), ['updated_by'], ['id']);

        // Create campaign_contacts table (many-to-many relationship)
        $campaignContactsTable = $schema->createTable('crm_campaign_contacts');
        $campaignContactsTable->addColumn('campaign_id', 'guid', ['notnull' => false]);
        $campaignContactsTable->addColumn('contact_id', 'guid', ['notnull' => false]);
        $campaignContactsTable->setPrimaryKey(['campaign_id', 'contact_id']);
        $campaignContactsTable->addForeignKeyConstraint($schema->getTable('crm_campaigns'), ['campaign_id'], ['id'], ['onDelete' => 'CASCADE']);
        $campaignContactsTable->addForeignKeyConstraint($schema->getTable('crm_contacts'), ['contact_id'], ['id'], ['onDelete' => 'CASCADE']);
    }

    public function down(Schema $schema): void
    {
        // down() automatically wrapped in transaction

        // Drop tables in reverse order to avoid foreign key constraints
        $schema->dropTable('crm_campaign_contacts');
        $schema->dropTable('crm_campaigns');
        $schema->dropTable('crm_email_templates');
    }
}
