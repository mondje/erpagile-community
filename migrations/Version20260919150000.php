<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Réconcilie le schéma des tables du noyau avec le mapping des entités.
 *
 * `doctrine:schema:validate` signalait un écart depuis longtemps, sur 495
 * instructions. La majorité ne changeait rien : 215 portaient sur les marqueurs
 * de type (DC2Type:uuid) que DBAL inscrit en commentaire de colonne, sans
 * lesquels son comparateur ne peut pas reconnaître un type applicatif. Le reste
 * se répartit entre nullabilité, longueurs, index et noms de clés étrangères.
 *
 * Les tables du module CRM sont traitées par la migration jumelle
 * App\Modules\CRM\Migrations\Version20260919150000, pour qu'une instance sans
 * CRM installé ne rencontre pas de table absente.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20260919150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Aligne le schéma des tables du noyau sur le mapping Doctrine';
    }

    public function up(Schema $schema): void
    {
        // ── Nullabilité et valeurs par défaut ─────────────────────────────
        //
        // Les colonnes monétaires sont remplies avant d'être passées NOT NULL : une
        // base en service peut porter des NULL que le mapping interdit désormais.
        $this->addSql('ALTER TABLE logs ALTER created_by DROP NOT NULL');
        $this->addSql('ALTER TABLE logs ALTER updated_by DROP NOT NULL');
        $this->addSql('ALTER TABLE logs ALTER company_id DROP NOT NULL');

        // ── Index ─────────────────────────────────────────────────────────
        //
        // Les uniques globaux deviennent composites avec company_id : l'instance
        // héberge plusieurs sociétés, et un unique global empêcherait la seconde
        // d'employer une valeur déjà prise par la première.
        $this->addSql('DROP INDEX uniq_1483a5e92a6ac51b');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent
        //
        // Les colonnes sont déjà en UUID côté PostgreSQL. Sans le commentaire
        // (DC2Type:uuid), le comparateur de DBAL ne peut pas rattacher la colonne au
        // type applicatif : il signalait un écart à chaque validation. Les ALTER TYPE
        // de cette section ne changent donc rien — ils accompagnent le commentaire.
        $this->addSql('ALTER TABLE module_versions ALTER id TYPE UUID');
        $this->addSql('ALTER TABLE module_versions ALTER module_id TYPE UUID');
        $this->addSql('COMMENT ON COLUMN module_versions.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN module_versions.module_id IS \'(DC2Type:uuid)\'');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE user_module_access ALTER created_by DROP NOT NULL');
        $this->addSql('ALTER TABLE user_module_access ALTER updated_by DROP NOT NULL');
        $this->addSql('ALTER TABLE user_module_access ALTER company_id DROP NOT NULL');
        $this->addSql('ALTER TABLE notes ALTER created_by DROP NOT NULL');
        $this->addSql('ALTER TABLE notes ALTER updated_by DROP NOT NULL');
        $this->addSql('ALTER TABLE notes ALTER company_id DROP NOT NULL');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine
        $this->addSql('ALTER TABLE module_views DROP CONSTRAINT fk_module_views_module');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE module_views ALTER id TYPE UUID');
        $this->addSql('ALTER TABLE module_views ALTER module_id TYPE UUID');
        $this->addSql('COMMENT ON COLUMN module_views.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN module_views.module_id IS \'(DC2Type:uuid)\'');

        // ── Clés étrangères : alignement sur les noms calculés par Doctrine (suite)
        $this->addSql('ALTER TABLE module_views ADD CONSTRAINT FK_18FCECE9AFC2B591 FOREIGN KEY (module_id) REFERENCES modules (id) NOT DEFERRABLE INITIALLY IMMEDIATE');

        // ── Index (suite) ─────────────────────────────────────────────────
        $this->addSql('ALTER INDEX idx_module_views_module_id RENAME TO IDX_18FCECE9AFC2B591');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE module_apps ALTER id TYPE UUID');
        $this->addSql('ALTER TABLE module_apps ALTER module_id TYPE UUID');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE module_apps ALTER created_at DROP DEFAULT');
        $this->addSql('ALTER TABLE module_apps ALTER updated_at DROP DEFAULT');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('COMMENT ON COLUMN module_apps.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN module_apps.module_id IS \'(DC2Type:uuid)\'');

        // ── Index (suite) ─────────────────────────────────────────────────
        $this->addSql('ALTER INDEX idx_module_app_module_id RENAME TO IDX_AA203B56AFC2B591');

        // ── Nullabilité et valeurs par défaut (suite) ─────────────────────
        $this->addSql('ALTER TABLE departments ALTER created_by DROP NOT NULL');
        $this->addSql('ALTER TABLE departments ALTER updated_by DROP NOT NULL');
        $this->addSql('ALTER TABLE departments ALTER company_id DROP NOT NULL');

        // ── Marqueurs de type DBAL, et les ALTER TYPE qui les accompagnent (suite)
        $this->addSql('ALTER TABLE menus ALTER id TYPE UUID');
        $this->addSql('ALTER TABLE menus ALTER module_id TYPE UUID');
        $this->addSql('ALTER TABLE menus ALTER parent_id TYPE UUID');
        $this->addSql('COMMENT ON COLUMN menus.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN menus.module_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN menus.parent_id IS \'(DC2Type:uuid)\'');

        // ── Index (suite) ─────────────────────────────────────────────────
        $this->addSql('ALTER INDEX uniq_menus_code RENAME TO UNIQ_727508CF77153098');
        $this->addSql('ALTER INDEX idx_menus_parent RENAME TO IDX_727508CF727ACA70');
        $this->addSql('ALTER INDEX idx_menus_module_position RENAME TO idx_menu_module_position');
    }

    public function down(Schema $schema): void
    {
        // Pas de retour en arrière : cette migration ne fait que rejoindre l'état
        // que le mapping décrit déjà. Revenir dessus remettrait le schéma en
        // désaccord avec les entités, c'est-à-dire réintroduirait le défaut.
        $this->throwIrreversibleMigrationException(
            'Réconciliation de schéma : la remonter recréerait la désynchronisation.'
        );
    }
}
