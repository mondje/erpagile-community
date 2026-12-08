<?php

declare(strict_types=1);

namespace App\Modules\CRM\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Rend les descriptifs optionnels.
 *
 * Cinq tables CRM déclaraient `description` NOT NULL sans valeur par défaut,
 * alors que les formulaires la présentent comme facultative : tout enregistrement
 * créé sans descriptif échouait sur une violation de contrainte (500).
 * Un descriptif est une annotation libre, jamais une donnée obligatoire.
 */
final class Version20260919090000 extends AbstractMigration
{
    private const TABLES = [
        'crm_activities',
        'crm_campaigns',
        'crm_opportunities',
        'crm_product_categories',
        'crm_products',
    ];

    public function getDescription(): string
    {
        return 'Make CRM description columns nullable';
    }

    public function up(Schema $schema): void
    {
        foreach (self::TABLES as $table) {
            $this->addSql(sprintf('ALTER TABLE %s ALTER description DROP NOT NULL', $table));
        }

        // Une campagne peut rester ouverte, un produit peut ne pas porter de
        // code-barres : ces deux colonnes bloquaient aussi la création.
        $this->addSql('ALTER TABLE crm_campaigns ALTER end_date DROP NOT NULL');
        $this->addSql('ALTER TABLE crm_products ALTER barcode DROP NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // Les lignes créées entre-temps peuvent porter des valeurs nulles : on les
        // comble avant de rétablir les contraintes.
        foreach (self::TABLES as $table) {
            $this->addSql(sprintf("UPDATE %s SET description = '' WHERE description IS NULL", $table));
            $this->addSql(sprintf('ALTER TABLE %s ALTER description SET NOT NULL', $table));
        }

        $this->addSql("UPDATE crm_products SET barcode = '' WHERE barcode IS NULL");
        $this->addSql('ALTER TABLE crm_products ALTER barcode SET NOT NULL');
        $this->addSql('UPDATE crm_campaigns SET end_date = start_date WHERE end_date IS NULL');
        $this->addSql('ALTER TABLE crm_campaigns ALTER end_date SET NOT NULL');
    }
}
