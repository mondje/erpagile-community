<?php

declare(strict_types=1);

namespace App\Modules\CRM\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Réconcilie le schéma des tables CRM avec le mapping des entités.
 *
 * Deux corrections vont au-delà du simple alignement, parce que le schéma était
 * juste et le mapping faux :
 *
 *  - les montants restent en NUMERIC(10,2). Les entités les déclaraient en
 *    Types::FLOAT, qui produit DOUBLE PRECISION : une synchronisation aveugle
 *    aurait converti chaque montant en virgule flottante binaire, où les cumuls
 *    dérivent. Le mapping est passé à Types::DECIMAL ;
 *  - l'unicité des identifiants métier devient composite avec company_id.
 *    Quatre index composites existaient déjà en base sans être déclarés, donc le
 *    schéma voulait les remplacer par des uniques globaux : deux sociétés de la
 *    même instance n'auraient plus pu émettre le même numéro de devis. Les
 *    autres tables suivent désormais le même motif.
 *
 * Deux tables étaient par ailleurs inutilisables par l'ORM :
 * crm_status_histories portait un changed_at NOT NULL non mappé, qui faisait
 * échouer toute insertion d'historique, et crm_activity_types n'avait ni société
 * ni horodatage.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20260919150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Aligne le schéma des tables CRM sur le mapping Doctrine';
    }

    public function up(Schema $schema): void
    {
        // ── Clés étrangères : alignement sur les noms calculés par Doctrine
        $this->addSql('ALTER TABLE crm_campaigns DROP CONSTRAINT FK_A219895D131A730F');
        $this->addSql('ALTER TABLE crm_campaigns DROP CONSTRAINT FK_A219895D979B1AD6');

        // ── Index ─────────────────────────────────────────────────────────
        //
        // Les uniques globaux deviennent composites avec company_id : l'instance
        // héberge plusieurs sociétés, et un unique global empêcherait la seconde
        // d'employer une valeur déjà prise par la première.
        $this->addSql('DROP INDEX uniq_b7fa89a05e237e06');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent
        //
        // Les colonnes sont déjà en UUID côté PostgreSQL. Sans le commentaire
        // (DC2Type:uuid), le comparateur de DBAL ne peut pas rattacher la colonne au
        // type applicatif : il signalait un écart à chaque validation. Les ALTER TYPE
        // de cette section ne changent donc rien — ils accompagnent le commentaire.
        $this->addSql('ALTER TABLE crm_campaigns ALTER id TYPE UUID');
        $this->addSql('ALTER TABLE crm_campaigns ALTER email_template_id TYPE UUID');

        // ── Nullabilité et valeurs par défaut ─────────────────────────────
        //
        // Les colonnes monétaires sont remplies avant d'être passées NOT NULL : une
        // base en service peut porter des NULL que le mapping interdit désormais.
        $this->addSql('ALTER TABLE crm_campaigns ALTER email_template_id SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_campaigns ALTER company_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_campaigns ALTER created_by TYPE UUID');
        $this->addSql('ALTER TABLE crm_campaigns ALTER updated_by TYPE UUID');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_campaigns ALTER name SET NOT NULL');
        $this->addSql('ALTER TABLE crm_campaigns ALTER start_date SET NOT NULL');
        $this->addSql('ALTER TABLE crm_campaigns ALTER status SET DEFAULT \'draft\'');
        $this->addSql('ALTER TABLE crm_campaigns ALTER status SET NOT NULL');

        // ── Types de colonnes réellement différents ───────────────────────
        $this->addSql('ALTER TABLE crm_campaigns ALTER created_at TYPE TIMESTAMP(0) WITHOUT TIME ZONE');
        $this->addSql('ALTER TABLE crm_campaigns ALTER updated_at TYPE TIMESTAMP(0) WITHOUT TIME ZONE');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('COMMENT ON COLUMN crm_campaigns.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_campaigns.email_template_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_campaigns.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_campaigns.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_campaigns.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_campaigns.created_at IS NULL');
        $this->addSql('COMMENT ON COLUMN crm_campaigns.updated_at IS NULL');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_campaigns ADD CONSTRAINT FK_A219895D131A730F FOREIGN KEY (email_template_id) REFERENCES crm_email_templates (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_campaigns ADD CONSTRAINT FK_A219895D979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');

        // ── Index (suite) ─────────────────────────────────────────────────
        $this->addSql('CREATE UNIQUE INDEX uniq_campaign_name_company ON crm_campaigns (name, company_id)');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_campaign_contacts DROP CONSTRAINT FK_AA16B257E7A1254A');
        $this->addSql('ALTER TABLE crm_campaign_contacts DROP CONSTRAINT FK_AA16B257F639F774');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_campaign_contacts ALTER campaign_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_campaign_contacts ALTER contact_id TYPE UUID');
        $this->addSql('COMMENT ON COLUMN crm_campaign_contacts.campaign_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_campaign_contacts.contact_id IS \'(DC2Type:uuid)\'');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_campaign_contacts ADD CONSTRAINT FK_AA16B257E7A1254A FOREIGN KEY (contact_id) REFERENCES crm_contacts (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_campaign_contacts ADD CONSTRAINT FK_AA16B257F639F774 FOREIGN KEY (campaign_id) REFERENCES crm_campaigns (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_product_categories DROP CONSTRAINT FK_5586B74E979B1AD6');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_product_categories ALTER id TYPE UUID');
        $this->addSql('ALTER TABLE crm_product_categories ALTER company_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_product_categories ALTER created_by TYPE UUID');
        $this->addSql('ALTER TABLE crm_product_categories ALTER updated_by TYPE UUID');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_product_categories ALTER name SET NOT NULL');

        // ── Types de colonnes réellement différents (suite) ───────────────
        $this->addSql('ALTER TABLE crm_product_categories ALTER created_at TYPE TIMESTAMP(0) WITHOUT TIME ZONE');
        $this->addSql('ALTER TABLE crm_product_categories ALTER updated_at TYPE TIMESTAMP(0) WITHOUT TIME ZONE');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('COMMENT ON COLUMN crm_product_categories.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_product_categories.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_product_categories.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_product_categories.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_product_categories.created_at IS NULL');
        $this->addSql('COMMENT ON COLUMN crm_product_categories.updated_at IS NULL');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_product_categories ADD CONSTRAINT FK_5586B74E979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');

        // ── Index (suite) ─────────────────────────────────────────────────
        $this->addSql('DROP INDEX idx_crm_status_histories_changed_by');

        // ── Colonnes ajoutées ou retirées ─────────────────────────────────
        //
        // crm_status_histories.changed_at et changed_by doublonnaient created_at et
        // created_by du trait Blamable, sans être mappés : leur contrainte NOT NULL
        // faisait échouer toute insertion d'historique.
        // crm_activity_types ne portait ni société ni horodatage : la table était
        // inutilisable par l'ORM.
        $this->addSql('ALTER TABLE crm_status_histories DROP changed_at');
        $this->addSql('ALTER TABLE crm_status_histories DROP changed_by');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_status_histories ALTER id TYPE UUID');
        $this->addSql('ALTER TABLE crm_status_histories ALTER created_by TYPE UUID');
        $this->addSql('ALTER TABLE crm_status_histories ALTER updated_by TYPE UUID');
        $this->addSql('ALTER TABLE crm_status_histories ALTER company_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_status_histories ALTER opportunity_id TYPE UUID');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_status_histories ALTER status SET DEFAULT \'open\'');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('COMMENT ON COLUMN crm_status_histories.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_status_histories.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_status_histories.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_status_histories.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_status_histories.opportunity_id IS \'(DC2Type:uuid)\'');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_status_histories ADD CONSTRAINT FK_B0284CCD9A34590F FOREIGN KEY (opportunity_id) REFERENCES crm_opportunities (id) NOT DEFERRABLE INITIALLY IMMEDIATE');

        // ── Index (suite) ─────────────────────────────────────────────────
        $this->addSql('ALTER INDEX idx_crm_status_histories_opportunity_id RENAME TO IDX_B0284CCD9A34590F');
        $this->addSql('ALTER INDEX idx_crm_status_histories_created_by RENAME TO IDX_B0284CCDDE12AB56');
        $this->addSql('ALTER INDEX idx_crm_status_histories_updated_by RENAME TO IDX_B0284CCD16FE72E1');
        $this->addSql('ALTER INDEX idx_crm_status_histories_company_id RENAME TO IDX_B0284CCD979B1AD6');
        $this->addSql('DROP INDEX uniq_crm_leads_phone2');
        $this->addSql('DROP INDEX uniq_crm_leads_phone');
        $this->addSql('DROP INDEX uniq_crm_leads_email');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_leads ALTER id TYPE UUID');
        $this->addSql('ALTER TABLE crm_leads ALTER company_id TYPE UUID');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_leads ALTER company_id DROP NOT NULL');
        $this->addSql('ALTER TABLE crm_leads ALTER status SET DEFAULT \'new\'');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_leads ALTER estimated_value TYPE NUMERIC(10, 2)');

        // ── Types de colonnes réellement différents (suite) ───────────────
        $this->addSql('ALTER TABLE crm_leads ALTER expected_close_date TYPE DATE');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_leads ALTER contact_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_leads ALTER customer_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_leads ALTER created_by TYPE UUID');
        $this->addSql('ALTER TABLE crm_leads ALTER updated_by TYPE UUID');
        $this->addSql('COMMENT ON COLUMN crm_leads.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_leads.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_leads.estimated_value IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN crm_leads.expected_close_date IS \'(DC2Type:date_immutable)\'');
        $this->addSql('COMMENT ON COLUMN crm_leads.contact_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_leads.customer_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_leads.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_leads.updated_by IS \'(DC2Type:uuid)\'');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_leads ADD CONSTRAINT FK_AB991A6AE7A1254A FOREIGN KEY (contact_id) REFERENCES crm_contacts (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_leads ADD CONSTRAINT FK_AB991A6A9395C3F3 FOREIGN KEY (customer_id) REFERENCES crm_customers (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_leads ADD CONSTRAINT FK_AB991A6ADE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_leads ADD CONSTRAINT FK_AB991A6A16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');

        // ── Index (suite) ─────────────────────────────────────────────────
        $this->addSql('CREATE UNIQUE INDEX uniq_lead_email_company ON crm_leads (email, company_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_lead_phone_company ON crm_leads (phone, company_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_lead_phone2_company ON crm_leads (phone2, company_id)');
        $this->addSql('ALTER INDEX idx_crm_leads_contact_id RENAME TO IDX_AB991A6AE7A1254A');
        $this->addSql('ALTER INDEX idx_crm_leads_customer_id RENAME TO IDX_AB991A6A9395C3F3');
        $this->addSql('ALTER INDEX idx_crm_leads_created_by RENAME TO IDX_AB991A6ADE12AB56');
        $this->addSql('ALTER INDEX idx_crm_leads_updated_by RENAME TO IDX_AB991A6A16FE72E1');
        $this->addSql('ALTER INDEX idx_crm_leads_company_id RENAME TO IDX_AB991A6A979B1AD6');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_customer_interactions DROP CONSTRAINT fk_crm_customer_interactions_customer');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_customer_interactions ALTER id TYPE UUID');
        $this->addSql('ALTER TABLE crm_customer_interactions ALTER customer_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_customer_interactions ALTER contact_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_customer_interactions ALTER opportunity_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_customer_interactions ALTER lead_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_customer_interactions ALTER company_id TYPE UUID');

        // ── Types de colonnes réellement différents (suite) ───────────────
        $this->addSql('ALTER TABLE crm_customer_interactions ALTER interaction_date TYPE TIMESTAMP(0) WITHOUT TIME ZONE');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_customer_interactions ALTER assigned_to_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_customer_interactions ALTER created_by TYPE UUID');
        $this->addSql('ALTER TABLE crm_customer_interactions ALTER updated_by TYPE UUID');
        $this->addSql('COMMENT ON COLUMN crm_customer_interactions.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_customer_interactions.customer_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_customer_interactions.contact_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_customer_interactions.opportunity_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_customer_interactions.lead_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_customer_interactions.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_customer_interactions.interaction_date IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN crm_customer_interactions.assigned_to_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_customer_interactions.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_customer_interactions.updated_by IS \'(DC2Type:uuid)\'');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_customer_interactions ADD CONSTRAINT FK_96B6C4249395C3F3 FOREIGN KEY (customer_id) REFERENCES crm_customers (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_customer_interactions ADD CONSTRAINT FK_96B6C424F4BD7827 FOREIGN KEY (assigned_to_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_customer_interactions ADD CONSTRAINT FK_96B6C424DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_customer_interactions ADD CONSTRAINT FK_96B6C42416FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');

        // ── Index (suite) ─────────────────────────────────────────────────
        $this->addSql('ALTER INDEX idx_crm_customer_interactions_company_id RENAME TO IDX_96B6C424979B1AD6');
        $this->addSql('ALTER INDEX idx_crm_customer_interactions_customer_id RENAME TO IDX_96B6C4249395C3F3');
        $this->addSql('ALTER INDEX idx_crm_customer_interactions_contact_id RENAME TO IDX_96B6C424E7A1254A');
        $this->addSql('ALTER INDEX idx_crm_customer_interactions_opportunity_id RENAME TO IDX_96B6C4249A34590F');
        $this->addSql('ALTER INDEX idx_crm_customer_interactions_lead_id RENAME TO IDX_96B6C42455458D');
        $this->addSql('ALTER INDEX idx_crm_customer_interactions_assigned_to_id RENAME TO IDX_96B6C424F4BD7827');
        $this->addSql('ALTER INDEX idx_crm_customer_interactions_created_by RENAME TO IDX_96B6C424DE12AB56');
        $this->addSql('ALTER INDEX idx_crm_customer_interactions_updated_by RENAME TO IDX_96B6C42416FE72E1');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_quote_items DROP CONSTRAINT FK_FC7F1084584665A');
        $this->addSql('ALTER TABLE crm_quote_items DROP CONSTRAINT FK_FC7F108979B1AD6');
        $this->addSql('ALTER TABLE crm_quote_items DROP CONSTRAINT FK_FC7F108DB805178');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_quote_items ALTER id TYPE UUID');
        $this->addSql('ALTER TABLE crm_quote_items ALTER product_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_quote_items ALTER quote_id TYPE UUID');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_quote_items ALTER quote_id SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_quote_items ALTER company_id TYPE UUID');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_quote_items ALTER description SET NOT NULL');
        $this->addSql('ALTER TABLE crm_quote_items ALTER quantity SET DEFAULT 1');
        $this->addSql('ALTER TABLE crm_quote_items ALTER quantity SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_quote_items ALTER unitprice TYPE NUMERIC(10, 2)');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_quote_items ALTER unitprice SET DEFAULT \'0\'');
        $this->addSql('UPDATE crm_quote_items SET unitprice = 0 WHERE unitprice IS NULL');
        $this->addSql('ALTER TABLE crm_quote_items ALTER unitprice SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_quote_items ALTER discount TYPE NUMERIC(10, 2)');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_quote_items ALTER discount SET DEFAULT \'0\'');
        $this->addSql('UPDATE crm_quote_items SET discount = 0 WHERE discount IS NULL');
        $this->addSql('ALTER TABLE crm_quote_items ALTER discount SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_quote_items ALTER taxamount TYPE NUMERIC(10, 2)');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_quote_items ALTER taxamount SET DEFAULT \'0\'');
        $this->addSql('UPDATE crm_quote_items SET taxamount = 0 WHERE taxamount IS NULL');
        $this->addSql('ALTER TABLE crm_quote_items ALTER taxamount SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_quote_items ALTER total TYPE NUMERIC(10, 2)');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_quote_items ALTER total SET DEFAULT \'0\'');
        $this->addSql('UPDATE crm_quote_items SET total = 0 WHERE total IS NULL');
        $this->addSql('ALTER TABLE crm_quote_items ALTER total SET NOT NULL');
        $this->addSql('ALTER TABLE crm_quote_items ALTER currency SET NOT NULL');

        // ── Types de colonnes réellement différents (suite) ───────────────
        $this->addSql('ALTER TABLE crm_quote_items ALTER created_at TYPE TIMESTAMP(0) WITHOUT TIME ZONE');
        $this->addSql('ALTER TABLE crm_quote_items ALTER updated_at TYPE TIMESTAMP(0) WITHOUT TIME ZONE');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_quote_items ALTER created_by TYPE UUID');
        $this->addSql('ALTER TABLE crm_quote_items ALTER updated_by TYPE UUID');
        $this->addSql('COMMENT ON COLUMN crm_quote_items.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_quote_items.product_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_quote_items.quote_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_quote_items.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_quote_items.unitprice IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN crm_quote_items.discount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN crm_quote_items.taxamount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN crm_quote_items.total IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN crm_quote_items.created_at IS NULL');
        $this->addSql('COMMENT ON COLUMN crm_quote_items.updated_at IS NULL');
        $this->addSql('COMMENT ON COLUMN crm_quote_items.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_quote_items.updated_by IS \'(DC2Type:uuid)\'');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_quote_items ADD CONSTRAINT FK_FC7F108DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_quote_items ADD CONSTRAINT FK_FC7F10816FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_quote_items ADD CONSTRAINT FK_FC7F1084584665A FOREIGN KEY (product_id) REFERENCES crm_products (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_quote_items ADD CONSTRAINT FK_FC7F108979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_quote_items ADD CONSTRAINT FK_FC7F108DB805178 FOREIGN KEY (quote_id) REFERENCES crm_quotes (id) NOT DEFERRABLE INITIALLY IMMEDIATE');

        // ── Index (suite) ─────────────────────────────────────────────────
        $this->addSql('ALTER INDEX idx_crm_quote_items_created_by RENAME TO IDX_FC7F108DE12AB56');
        $this->addSql('ALTER INDEX idx_crm_quote_items_updated_by RENAME TO IDX_FC7F10816FE72E1');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_activities ALTER id TYPE UUID');
        $this->addSql('ALTER TABLE crm_activities ALTER company_id TYPE UUID');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_activities ALTER completed SET DEFAULT false');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_activities ALTER activity_type_id TYPE UUID');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_activities ALTER activity_type_id SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_activities ALTER opportunity_id TYPE UUID');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_activities ALTER opportunity_id SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_activities ALTER assigned_to_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_activities ALTER created_by TYPE UUID');
        $this->addSql('ALTER TABLE crm_activities ALTER updated_by TYPE UUID');
        $this->addSql('COMMENT ON COLUMN crm_activities.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_activities.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_activities.activity_type_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_activities.opportunity_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_activities.assigned_to_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_activities.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_activities.updated_by IS \'(DC2Type:uuid)\'');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_activities ADD CONSTRAINT FK_F06F996DC51EFA73 FOREIGN KEY (activity_type_id) REFERENCES crm_activity_types (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_activities ADD CONSTRAINT FK_F06F996D9A34590F FOREIGN KEY (opportunity_id) REFERENCES crm_opportunities (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_activities ADD CONSTRAINT FK_F06F996DF4BD7827 FOREIGN KEY (assigned_to_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_activities ADD CONSTRAINT FK_F06F996DDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_activities ADD CONSTRAINT FK_F06F996D16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');

        // ── Index (suite) ─────────────────────────────────────────────────
        $this->addSql('ALTER INDEX idx_crm_activities_activity_type_id RENAME TO IDX_F06F996DC51EFA73');
        $this->addSql('ALTER INDEX idx_crm_activities_opportunity_id RENAME TO IDX_F06F996D9A34590F');
        $this->addSql('ALTER INDEX idx_crm_activities_assigned_to_id RENAME TO IDX_F06F996DF4BD7827');
        $this->addSql('ALTER INDEX idx_crm_activities_created_by RENAME TO IDX_F06F996DDE12AB56');
        $this->addSql('ALTER INDEX idx_crm_activities_updated_by RENAME TO IDX_F06F996D16FE72E1');
        $this->addSql('ALTER INDEX idx_crm_activities_company_id RENAME TO IDX_F06F996D979B1AD6');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_customers ALTER id TYPE UUID');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_customers ALTER type SET DEFAULT \'individual\'');
        $this->addSql('ALTER TABLE crm_customers ALTER email SET NOT NULL');

        // ── Types de colonnes réellement différents (suite) ───────────────
        $this->addSql('ALTER TABLE crm_customers ALTER email TYPE VARCHAR(255)');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_customers ALTER company_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_customers ALTER created_by TYPE UUID');
        $this->addSql('ALTER TABLE crm_customers ALTER updated_by TYPE UUID');
        $this->addSql('COMMENT ON COLUMN crm_customers.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_customers.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_customers.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_customers.updated_by IS \'(DC2Type:uuid)\'');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_customers ADD CONSTRAINT FK_2339B30CDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_customers ADD CONSTRAINT FK_2339B30C16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_customers ADD CONSTRAINT FK_2339B30C979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');

        // ── Index (suite) ─────────────────────────────────────────────────
        $this->addSql('CREATE UNIQUE INDEX uniq_customer_name_company ON crm_customers (name, company_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_customer_email_company ON crm_customers (email, company_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_customer_phone_company ON crm_customers (phone, company_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_customer_phone2_company ON crm_customers (phone2, company_id)');
        $this->addSql('ALTER INDEX idx_crm_customers_created_by RENAME TO IDX_2339B30CDE12AB56');
        $this->addSql('ALTER INDEX idx_crm_customers_updated_by RENAME TO IDX_2339B30C16FE72E1');
        $this->addSql('ALTER INDEX idx_crm_customers_company_id RENAME TO IDX_2339B30C979B1AD6');
        $this->addSql('DROP INDEX uniq_crm_activity_types_name');

        // ── Colonnes ajoutées ou retirées (suite) ─────────────────────────
        $this->addSql('ALTER TABLE crm_activity_types ADD created_by UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE crm_activity_types ADD updated_by UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE crm_activity_types ADD company_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE crm_activity_types ADD description TEXT DEFAULT NULL');
        // Défaut transitoire : un ADD NOT NULL sans valeur échoue sur une table peuplée.
        $this->addSql('ALTER TABLE crm_activity_types ADD created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT NOW()');
        $this->addSql('ALTER TABLE crm_activity_types ALTER created_at DROP DEFAULT');
        // Défaut transitoire : un ADD NOT NULL sans valeur échoue sur une table peuplée.
        $this->addSql('ALTER TABLE crm_activity_types ADD updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT NOW()');
        $this->addSql('ALTER TABLE crm_activity_types ALTER updated_at DROP DEFAULT');
        $this->addSql('ALTER TABLE crm_activity_types DROP color');
        $this->addSql('ALTER TABLE crm_activity_types DROP icon');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_activity_types ALTER id TYPE UUID');

        // ── Types de colonnes réellement différents (suite) ───────────────
        $this->addSql('ALTER TABLE crm_activity_types ALTER name TYPE VARCHAR(255)');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('COMMENT ON COLUMN crm_activity_types.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_activity_types.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_activity_types.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_activity_types.id IS \'(DC2Type:uuid)\'');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_activity_types ADD CONSTRAINT FK_A64DAAFEDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_activity_types ADD CONSTRAINT FK_A64DAAFE16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_activity_types ADD CONSTRAINT FK_A64DAAFE979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');

        // ── Index (suite) ─────────────────────────────────────────────────
        $this->addSql('CREATE INDEX IDX_A64DAAFEDE12AB56 ON crm_activity_types (created_by)');
        $this->addSql('CREATE INDEX IDX_A64DAAFE16FE72E1 ON crm_activity_types (updated_by)');
        $this->addSql('CREATE INDEX IDX_A64DAAFE979B1AD6 ON crm_activity_types (company_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_activity_type_name_company ON crm_activity_types (name, company_id)');
        $this->addSql('DROP INDEX uniq_crm_opportunities_title');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_opportunities ALTER id TYPE UUID');
        $this->addSql('ALTER TABLE crm_opportunities ALTER estimated_value TYPE NUMERIC(10, 2)');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_opportunities ALTER estimated_value SET DEFAULT \'0\'');
        $this->addSql('ALTER TABLE crm_opportunities ALTER estimated_value DROP NOT NULL');
        $this->addSql('ALTER TABLE crm_opportunities ALTER status SET DEFAULT \'open\'');
        $this->addSql('ALTER TABLE crm_opportunities ALTER stage SET DEFAULT \'prospecting\'');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_opportunities ALTER contact_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_opportunities ALTER customer_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_opportunities ALTER assigned_to_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_opportunities ALTER company_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_opportunities ALTER created_by TYPE UUID');
        $this->addSql('ALTER TABLE crm_opportunities ALTER updated_by TYPE UUID');
        $this->addSql('COMMENT ON COLUMN crm_opportunities.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_opportunities.estimated_value IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN crm_opportunities.contact_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_opportunities.customer_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_opportunities.assigned_to_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_opportunities.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_opportunities.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_opportunities.updated_by IS \'(DC2Type:uuid)\'');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_opportunities ADD CONSTRAINT FK_31E028FBE7A1254A FOREIGN KEY (contact_id) REFERENCES crm_contacts (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_opportunities ADD CONSTRAINT FK_31E028FB9395C3F3 FOREIGN KEY (customer_id) REFERENCES crm_customers (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_opportunities ADD CONSTRAINT FK_31E028FBF4BD7827 FOREIGN KEY (assigned_to_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_opportunities ADD CONSTRAINT FK_31E028FBDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_opportunities ADD CONSTRAINT FK_31E028FB16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_opportunities ADD CONSTRAINT FK_31E028FB979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');

        // ── Index (suite) ─────────────────────────────────────────────────
        $this->addSql('ALTER INDEX idx_crm_opportunities_contact_id RENAME TO IDX_31E028FBE7A1254A');
        $this->addSql('ALTER INDEX idx_crm_opportunities_customer_id RENAME TO IDX_31E028FB9395C3F3');
        $this->addSql('ALTER INDEX idx_crm_opportunities_assigned_to_id RENAME TO IDX_31E028FBF4BD7827');
        $this->addSql('ALTER INDEX idx_crm_opportunities_created_by RENAME TO IDX_31E028FBDE12AB56');
        $this->addSql('ALTER INDEX idx_crm_opportunities_updated_by RENAME TO IDX_31E028FB16FE72E1');
        $this->addSql('ALTER INDEX idx_crm_opportunities_company_id RENAME TO IDX_31E028FB979B1AD6');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_email_templates DROP CONSTRAINT FK_4E769031979B1AD6');

        // ── Index (suite) ─────────────────────────────────────────────────
        $this->addSql('DROP INDEX uniq_8d93d6495e237e06');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_email_templates ALTER id TYPE UUID');
        $this->addSql('ALTER TABLE crm_email_templates ALTER company_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_email_templates ALTER created_by TYPE UUID');
        $this->addSql('ALTER TABLE crm_email_templates ALTER updated_by TYPE UUID');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_email_templates ALTER name SET NOT NULL');
        $this->addSql('ALTER TABLE crm_email_templates ALTER subject SET NOT NULL');
        $this->addSql('ALTER TABLE crm_email_templates ALTER body SET NOT NULL');

        // ── Types de colonnes réellement différents (suite) ───────────────
        $this->addSql('ALTER TABLE crm_email_templates ALTER created_at TYPE TIMESTAMP(0) WITHOUT TIME ZONE');
        $this->addSql('ALTER TABLE crm_email_templates ALTER updated_at TYPE TIMESTAMP(0) WITHOUT TIME ZONE');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('COMMENT ON COLUMN crm_email_templates.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_email_templates.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_email_templates.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_email_templates.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_email_templates.created_at IS NULL');
        $this->addSql('COMMENT ON COLUMN crm_email_templates.updated_at IS NULL');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_email_templates ADD CONSTRAINT FK_4E769031979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');

        // ── Index (suite) ─────────────────────────────────────────────────
        $this->addSql('CREATE UNIQUE INDEX uniq_email_template_name_company ON crm_email_templates (name, company_id)');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_sales_orders DROP CONSTRAINT FK_FB3B6DA29395C3F3');
        $this->addSql('ALTER TABLE crm_sales_orders DROP CONSTRAINT FK_FB3B6DA2979B1AD6');
        $this->addSql('ALTER TABLE crm_sales_orders DROP CONSTRAINT FK_FB3B6DA2E7A1254A');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_sales_orders ALTER id TYPE UUID');
        $this->addSql('ALTER TABLE crm_sales_orders ALTER contact_id TYPE UUID');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_sales_orders ALTER contact_id SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_sales_orders ALTER customer_id TYPE UUID');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_sales_orders ALTER customer_id DROP NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_sales_orders ALTER company_id TYPE UUID');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_sales_orders ALTER status SET DEFAULT \'draft\'');
        $this->addSql('ALTER TABLE crm_sales_orders ALTER status SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_sales_orders ALTER subtotal TYPE NUMERIC(10, 2)');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_sales_orders ALTER subtotal SET DEFAULT \'0\'');
        $this->addSql('UPDATE crm_sales_orders SET subtotal = 0 WHERE subtotal IS NULL');
        $this->addSql('ALTER TABLE crm_sales_orders ALTER subtotal SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_sales_orders ALTER taxrate TYPE NUMERIC(5, 2)');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_sales_orders ALTER taxrate SET DEFAULT \'0\'');
        $this->addSql('UPDATE crm_sales_orders SET taxrate = 0 WHERE taxrate IS NULL');
        $this->addSql('ALTER TABLE crm_sales_orders ALTER taxrate SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_sales_orders ALTER taxamount TYPE NUMERIC(10, 2)');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_sales_orders ALTER taxamount SET DEFAULT \'0\'');
        $this->addSql('UPDATE crm_sales_orders SET taxamount = 0 WHERE taxamount IS NULL');
        $this->addSql('ALTER TABLE crm_sales_orders ALTER taxamount SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_sales_orders ALTER total TYPE NUMERIC(10, 2)');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_sales_orders ALTER total SET DEFAULT \'0\'');
        $this->addSql('UPDATE crm_sales_orders SET total = 0 WHERE total IS NULL');
        $this->addSql('ALTER TABLE crm_sales_orders ALTER total SET NOT NULL');
        $this->addSql('ALTER TABLE crm_sales_orders ALTER currency SET NOT NULL');

        // ── Types de colonnes réellement différents (suite) ───────────────
        $this->addSql('ALTER TABLE crm_sales_orders ALTER created_at TYPE TIMESTAMP(0) WITHOUT TIME ZONE');
        $this->addSql('ALTER TABLE crm_sales_orders ALTER updated_at TYPE TIMESTAMP(0) WITHOUT TIME ZONE');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_sales_orders ALTER created_by TYPE UUID');
        $this->addSql('ALTER TABLE crm_sales_orders ALTER updated_by TYPE UUID');
        $this->addSql('COMMENT ON COLUMN crm_sales_orders.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_sales_orders.contact_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_sales_orders.customer_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_sales_orders.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_sales_orders.subtotal IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN crm_sales_orders.taxrate IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN crm_sales_orders.taxamount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN crm_sales_orders.total IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN crm_sales_orders.created_at IS NULL');
        $this->addSql('COMMENT ON COLUMN crm_sales_orders.updated_at IS NULL');
        $this->addSql('COMMENT ON COLUMN crm_sales_orders.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_sales_orders.updated_by IS \'(DC2Type:uuid)\'');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_sales_orders ADD CONSTRAINT FK_FB3B6DA2DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_sales_orders ADD CONSTRAINT FK_FB3B6DA216FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_sales_orders ADD CONSTRAINT FK_FB3B6DA29395C3F3 FOREIGN KEY (customer_id) REFERENCES crm_customers (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_sales_orders ADD CONSTRAINT FK_FB3B6DA2979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_sales_orders ADD CONSTRAINT FK_FB3B6DA2E7A1254A FOREIGN KEY (contact_id) REFERENCES crm_contacts (id) NOT DEFERRABLE INITIALLY IMMEDIATE');

        // ── Index (suite) ─────────────────────────────────────────────────
        $this->addSql('ALTER INDEX idx_crm_sales_orders_created_by RENAME TO IDX_FB3B6DA2DE12AB56');
        $this->addSql('ALTER INDEX idx_crm_sales_orders_updated_by RENAME TO IDX_FB3B6DA216FE72E1');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_contacts DROP CONSTRAINT fk_crm_contacts_customer');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_contacts ALTER id TYPE UUID');
        $this->addSql('ALTER TABLE crm_contacts ALTER customer_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_contacts ALTER company_id TYPE UUID');

        // ── Types de colonnes réellement différents (suite) ───────────────
        $this->addSql('ALTER TABLE crm_contacts ALTER first_name TYPE VARCHAR(255)');
        $this->addSql('ALTER TABLE crm_contacts ALTER last_name TYPE VARCHAR(255)');
        $this->addSql('ALTER TABLE crm_contacts ALTER email TYPE VARCHAR(255)');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_contacts ALTER created_by TYPE UUID');
        $this->addSql('ALTER TABLE crm_contacts ALTER updated_by TYPE UUID');
        $this->addSql('COMMENT ON COLUMN crm_contacts.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_contacts.customer_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_contacts.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_contacts.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_contacts.updated_by IS \'(DC2Type:uuid)\'');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_contacts ADD CONSTRAINT FK_5DC758D89395C3F3 FOREIGN KEY (customer_id) REFERENCES crm_customers (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_contacts ADD CONSTRAINT FK_5DC758D8DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_contacts ADD CONSTRAINT FK_5DC758D816FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');

        // ── Index (suite) ─────────────────────────────────────────────────
        $this->addSql('CREATE UNIQUE INDEX uniq_contact_email_company ON crm_contacts (email, company_id)');
        $this->addSql('ALTER INDEX idx_crm_contacts_customer_id RENAME TO IDX_5DC758D89395C3F3');
        $this->addSql('ALTER INDEX idx_crm_contacts_created_by RENAME TO IDX_5DC758D8DE12AB56');
        $this->addSql('ALTER INDEX idx_crm_contacts_updated_by RENAME TO IDX_5DC758D816FE72E1');
        $this->addSql('ALTER INDEX idx_crm_contacts_company_id RENAME TO IDX_5DC758D8979B1AD6');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_quotes DROP CONSTRAINT FK_890B39049395C3F3');
        $this->addSql('ALTER TABLE crm_quotes DROP CONSTRAINT FK_890B3904979B1AD6');
        $this->addSql('ALTER TABLE crm_quotes DROP CONSTRAINT FK_890B3904E7A1254A');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_quotes ALTER id TYPE UUID');
        $this->addSql('ALTER TABLE crm_quotes ALTER contact_id TYPE UUID');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_quotes ALTER contact_id SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_quotes ALTER customer_id TYPE UUID');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_quotes ALTER customer_id DROP NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_quotes ALTER company_id TYPE UUID');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_quotes ALTER status SET DEFAULT \'draft\'');
        $this->addSql('ALTER TABLE crm_quotes ALTER status SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_quotes ALTER subtotal TYPE NUMERIC(10, 2)');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_quotes ALTER subtotal SET DEFAULT \'0\'');
        $this->addSql('UPDATE crm_quotes SET subtotal = 0 WHERE subtotal IS NULL');
        $this->addSql('ALTER TABLE crm_quotes ALTER subtotal SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_quotes ALTER taxrate TYPE NUMERIC(5, 2)');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_quotes ALTER taxrate SET DEFAULT \'0\'');
        $this->addSql('UPDATE crm_quotes SET taxrate = 0 WHERE taxrate IS NULL');
        $this->addSql('ALTER TABLE crm_quotes ALTER taxrate SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_quotes ALTER taxamount TYPE NUMERIC(10, 2)');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_quotes ALTER taxamount SET DEFAULT \'0\'');
        $this->addSql('UPDATE crm_quotes SET taxamount = 0 WHERE taxamount IS NULL');
        $this->addSql('ALTER TABLE crm_quotes ALTER taxamount SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_quotes ALTER total TYPE NUMERIC(10, 2)');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_quotes ALTER total SET DEFAULT \'0\'');
        $this->addSql('UPDATE crm_quotes SET total = 0 WHERE total IS NULL');
        $this->addSql('ALTER TABLE crm_quotes ALTER total SET NOT NULL');
        $this->addSql('ALTER TABLE crm_quotes ALTER currency SET NOT NULL');

        // ── Types de colonnes réellement différents (suite) ───────────────
        $this->addSql('ALTER TABLE crm_quotes ALTER created_at TYPE TIMESTAMP(0) WITHOUT TIME ZONE');
        $this->addSql('ALTER TABLE crm_quotes ALTER updated_at TYPE TIMESTAMP(0) WITHOUT TIME ZONE');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_quotes ALTER created_by TYPE UUID');
        $this->addSql('ALTER TABLE crm_quotes ALTER updated_by TYPE UUID');
        $this->addSql('COMMENT ON COLUMN crm_quotes.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_quotes.contact_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_quotes.customer_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_quotes.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_quotes.subtotal IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN crm_quotes.taxrate IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN crm_quotes.taxamount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN crm_quotes.total IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN crm_quotes.created_at IS NULL');
        $this->addSql('COMMENT ON COLUMN crm_quotes.updated_at IS NULL');
        $this->addSql('COMMENT ON COLUMN crm_quotes.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_quotes.updated_by IS \'(DC2Type:uuid)\'');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_quotes ADD CONSTRAINT FK_890B3904DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_quotes ADD CONSTRAINT FK_890B390416FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_quotes ADD CONSTRAINT FK_890B39049395C3F3 FOREIGN KEY (customer_id) REFERENCES crm_customers (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_quotes ADD CONSTRAINT FK_890B3904979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_quotes ADD CONSTRAINT FK_890B3904E7A1254A FOREIGN KEY (contact_id) REFERENCES crm_contacts (id) NOT DEFERRABLE INITIALLY IMMEDIATE');

        // ── Index (suite) ─────────────────────────────────────────────────
        $this->addSql('ALTER INDEX idx_crm_quotes_created_by RENAME TO IDX_890B3904DE12AB56');
        $this->addSql('ALTER INDEX idx_crm_quotes_updated_by RENAME TO IDX_890B390416FE72E1');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_sales_order_items DROP CONSTRAINT fk_8dadfd2fe589273');
        $this->addSql('ALTER TABLE crm_sales_order_items DROP CONSTRAINT FK_8DADFD2F4584665A');
        $this->addSql('ALTER TABLE crm_sales_order_items DROP CONSTRAINT FK_8DADFD2F979B1AD6');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER id TYPE UUID');
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER product_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER company_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER salesorder_id TYPE UUID');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER salesorder_id SET NOT NULL');
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER description SET NOT NULL');
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER quantity SET DEFAULT 1');
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER quantity SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER unitprice TYPE NUMERIC(10, 2)');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER unitprice SET DEFAULT \'0\'');
        $this->addSql('UPDATE crm_sales_order_items SET unitprice = 0 WHERE unitprice IS NULL');
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER unitprice SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER discount TYPE NUMERIC(10, 2)');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER discount SET DEFAULT \'0\'');
        $this->addSql('UPDATE crm_sales_order_items SET discount = 0 WHERE discount IS NULL');
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER discount SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER taxamount TYPE NUMERIC(10, 2)');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER taxamount SET DEFAULT \'0\'');
        $this->addSql('UPDATE crm_sales_order_items SET taxamount = 0 WHERE taxamount IS NULL');
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER taxamount SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER total TYPE NUMERIC(10, 2)');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER total SET DEFAULT \'0\'');
        $this->addSql('UPDATE crm_sales_order_items SET total = 0 WHERE total IS NULL');
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER total SET NOT NULL');
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER currency SET NOT NULL');

        // ── Types de colonnes réellement différents (suite) ───────────────
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER created_at TYPE TIMESTAMP(0) WITHOUT TIME ZONE');
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER updated_at TYPE TIMESTAMP(0) WITHOUT TIME ZONE');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER created_by TYPE UUID');
        $this->addSql('ALTER TABLE crm_sales_order_items ALTER updated_by TYPE UUID');
        $this->addSql('COMMENT ON COLUMN crm_sales_order_items.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_sales_order_items.product_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_sales_order_items.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_sales_order_items.salesorder_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_sales_order_items.unitprice IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN crm_sales_order_items.discount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN crm_sales_order_items.taxamount IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN crm_sales_order_items.total IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN crm_sales_order_items.created_at IS NULL');
        $this->addSql('COMMENT ON COLUMN crm_sales_order_items.updated_at IS NULL');
        $this->addSql('COMMENT ON COLUMN crm_sales_order_items.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_sales_order_items.updated_by IS \'(DC2Type:uuid)\'');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_sales_order_items ADD CONSTRAINT FK_8DADFD2FF72EF025 FOREIGN KEY (salesorder_id) REFERENCES crm_sales_orders (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_sales_order_items ADD CONSTRAINT FK_8DADFD2FDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_sales_order_items ADD CONSTRAINT FK_8DADFD2F16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_sales_order_items ADD CONSTRAINT FK_8DADFD2F4584665A FOREIGN KEY (product_id) REFERENCES crm_products (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_sales_order_items ADD CONSTRAINT FK_8DADFD2F979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');

        // ── Index (suite) ─────────────────────────────────────────────────
        $this->addSql('ALTER INDEX idx_8dadfd2fe589273 RENAME TO IDX_8DADFD2FF72EF025');
        $this->addSql('ALTER INDEX idx_crm_sales_order_items_created_by RENAME TO IDX_8DADFD2FDE12AB56');
        $this->addSql('ALTER INDEX idx_crm_sales_order_items_updated_by RENAME TO IDX_8DADFD2F16FE72E1');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_products DROP CONSTRAINT FK_DD3D17F112469DE2');
        $this->addSql('ALTER TABLE crm_products DROP CONSTRAINT FK_DD3D17F1979B1AD6');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_products ALTER id TYPE UUID');
        $this->addSql('ALTER TABLE crm_products ALTER category_id TYPE UUID');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_products ALTER category_id DROP NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_products ALTER company_id TYPE UUID');
        $this->addSql('ALTER TABLE crm_products ALTER created_by TYPE UUID');
        $this->addSql('ALTER TABLE crm_products ALTER updated_by TYPE UUID');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_products ALTER name SET NOT NULL');
        $this->addSql('ALTER TABLE crm_products ALTER sku SET NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE crm_products ALTER price TYPE NUMERIC(10, 2)');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE crm_products ALTER price SET DEFAULT \'0\'');
        $this->addSql('UPDATE crm_products SET price = 0 WHERE price IS NULL');
        $this->addSql('ALTER TABLE crm_products ALTER price SET NOT NULL');
        $this->addSql('ALTER TABLE crm_products ALTER currency SET NOT NULL');

        // ── Types de colonnes réellement différents (suite) ───────────────
        $this->addSql('ALTER TABLE crm_products ALTER created_at TYPE TIMESTAMP(0) WITHOUT TIME ZONE');
        $this->addSql('ALTER TABLE crm_products ALTER updated_at TYPE TIMESTAMP(0) WITHOUT TIME ZONE');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('COMMENT ON COLUMN crm_products.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_products.category_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_products.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_products.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_products.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN crm_products.price IS \'(DC2Type:numeric_float)\'');
        $this->addSql('COMMENT ON COLUMN crm_products.created_at IS NULL');
        $this->addSql('COMMENT ON COLUMN crm_products.updated_at IS NULL');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE crm_products ADD CONSTRAINT FK_DD3D17F112469DE2 FOREIGN KEY (category_id) REFERENCES crm_product_categories (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE crm_products ADD CONSTRAINT FK_DD3D17F1979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        // Irréversible : la migration retire des colonnes orphelines
        // (crm_status_histories.changed_at, crm_activity_types.color et icon) dont
        // le contenu n'est plus décrit par aucune entité.
        $this->throwIrreversibleMigrationException(
            'Réconciliation de schéma : des colonnes orphelines sont retirées.'
        );
    }
}
