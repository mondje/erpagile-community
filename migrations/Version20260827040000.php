<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Fix module_apps table - add timestamps and fix unique constraint.
 */
final class Version20260827040000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Fix module_apps table - add timestamps and fix unique constraint';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE module_apps ADD COLUMN IF NOT EXISTS created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT NOW()');
        $this->addSql('ALTER TABLE module_apps ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL DEFAULT NOW()');
        $this->addSql('ALTER TABLE module_apps ALTER COLUMN enabled SET DEFAULT TRUE');
        $this->addSql('DO $$
            BEGIN
                ALTER TABLE module_apps DROP CONSTRAINT IF EXISTS uniq_module_app_code;
            EXCEPTION
                WHEN undefined_object THEN
                    NULL;
            END
        $$;');
        $this->addSql('DO $$
            BEGIN
                DROP INDEX IF EXISTS uniq_module_app_code;
            EXCEPTION
                WHEN undefined_object THEN
                    NULL;
            END
        $$;');
        $this->addSql('CREATE UNIQUE INDEX uniq_module_app_code ON module_apps (module_id, code)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE module_apps DROP COLUMN IF EXISTS created_at');
        $this->addSql('ALTER TABLE module_apps DROP COLUMN IF EXISTS updated_at');
        $this->addSql('ALTER TABLE module_apps ALTER COLUMN enabled DROP DEFAULT');
        $this->addSql('DO $$ BEGIN BEGIN DROP INDEX IF EXISTS uniq_module_app_code; EXCEPTION WHEN undefined_object THEN END END; $$');
    }
}
