<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ajoute ModuleView.resource : le segment de ressource de l'URL frontend
 * (/{module}/{resource}). Sans lui, toutes les vues d'un même viewType dans un
 * module sont indiscernables et la première trouvée est servie pour toutes les URLs.
 */
final class Version20260828120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add resource discriminator to module_views';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE module_views ADD resource VARCHAR(100) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_module_views_resource ON module_views (module_id, view_type, resource)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_module_views_resource');
        $this->addSql('ALTER TABLE module_views DROP resource');
    }
}
