<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260322143809 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(<<<'SQL'
            CREATE TABLE "companies" (id UUID NOT NULL, name VARCHAR(255) NOT NULL, description VARCHAR(255) DEFAULT NULL, email VARCHAR(255) DEFAULT NULL, phone VARCHAR(255) DEFAULT NULL, address VARCHAR(255) DEFAULT NULL, address2 VARCHAR(255) DEFAULT NULL, website VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX UNIQ_8244AA3A5E237E06 ON "companies" (name)
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN "companies".id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE "departments" (id UUID NOT NULL, manager_id UUID NOT NULL, created_by UUID NOT NULL, updated_by UUID NOT NULL, company_id UUID NOT NULL, name VARCHAR(255) NOT NULL, description TEXT DEFAULT NULL, employees_count INT DEFAULT 0, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_16AEB8D4783E3463 ON "departments" (manager_id)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_16AEB8D4DE12AB56 ON "departments" (created_by)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_16AEB8D416FE72E1 ON "departments" (updated_by)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_16AEB8D4979B1AD6 ON "departments" (company_id)
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN "departments".id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN "departments".manager_id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN "departments".created_by IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN "departments".updated_by IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN "departments".company_id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE logs (id UUID NOT NULL, created_by UUID NOT NULL, updated_by UUID NOT NULL, company_id UUID NOT NULL, action VARCHAR(255) NOT NULL, description TEXT DEFAULT NULL, ip_address VARCHAR(45) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_F08FC65CDE12AB56 ON logs (created_by)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_F08FC65C16FE72E1 ON logs (updated_by)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_F08FC65C979B1AD6 ON logs (company_id)
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN logs.id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN logs.created_by IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN logs.updated_by IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN logs.company_id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE modules (id UUID NOT NULL, code VARCHAR(50) NOT NULL, name VARCHAR(150) NOT NULL, icon VARCHAR(100) DEFAULT NULL, route VARCHAR(100) DEFAULT NULL, enabled BOOLEAN DEFAULT true NOT NULL, version VARCHAR(20) DEFAULT '1.0.0' NOT NULL, installed BOOLEAN DEFAULT true NOT NULL, is_core BOOLEAN DEFAULT false NOT NULL, dependencies JSON DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX UNIQ_2EB743D777153098 ON modules (code)
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN modules.id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE "notes" (id UUID NOT NULL, created_by UUID NOT NULL, updated_by UUID NOT NULL, company_id UUID NOT NULL, content TEXT NOT NULL, related_entity_class VARCHAR(255) NOT NULL, related_entity_id BYTEA NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_11BA68CDE12AB56 ON "notes" (created_by)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_11BA68C16FE72E1 ON "notes" (updated_by)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_11BA68C979B1AD6 ON "notes" (company_id)
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN "notes".id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN "notes".created_by IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN "notes".updated_by IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN "notes".company_id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN "notes".related_entity_id IS '(DC2Type:uuid_binary_ordered_time)'
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE permissions (id UUID NOT NULL, module_id UUID DEFAULT NULL, name VARCHAR(150) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX UNIQ_2DEDCC6F5E237E06 ON permissions (name)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_2DEDCC6FAFC2B591 ON permissions (module_id)
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN permissions.id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN permissions.module_id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE roles (id UUID NOT NULL, module_id UUID DEFAULT NULL, name VARCHAR(100) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX UNIQ_B63E2EC75E237E06 ON roles (name)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_B63E2EC7AFC2B591 ON roles (module_id)
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN roles.id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN roles.module_id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE role_permissions (role_id UUID NOT NULL, permission_id UUID NOT NULL, PRIMARY KEY(role_id, permission_id))
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_1FBA94E6D60322AC ON role_permissions (role_id)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_1FBA94E6FED90CCA ON role_permissions (permission_id)
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN role_permissions.role_id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN role_permissions.permission_id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE user_module_access (id UUID NOT NULL, user_id UUID NOT NULL, module_id UUID NOT NULL, created_by UUID NOT NULL, updated_by UUID NOT NULL, company_id UUID NOT NULL, access_level VARCHAR(20) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_42E4C62BA76ED395 ON user_module_access (user_id)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_42E4C62BAFC2B591 ON user_module_access (module_id)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_42E4C62BDE12AB56 ON user_module_access (created_by)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_42E4C62B16FE72E1 ON user_module_access (updated_by)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_42E4C62B979B1AD6 ON user_module_access (company_id)
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN user_module_access.id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN user_module_access.user_id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN user_module_access.module_id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN user_module_access.created_by IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN user_module_access.updated_by IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN user_module_access.company_id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE user_module_access_roles (user_module_access_id UUID NOT NULL, role_id UUID NOT NULL, PRIMARY KEY(user_module_access_id, role_id))
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_1D3BA514689E3ADA ON user_module_access_roles (user_module_access_id)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_1D3BA514D60322AC ON user_module_access_roles (role_id)
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN user_module_access_roles.user_module_access_id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN user_module_access_roles.role_id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE user_module_access_permissions (user_module_access_id UUID NOT NULL, permission_id UUID NOT NULL, PRIMARY KEY(user_module_access_id, permission_id))
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_9D8261DE689E3ADA ON user_module_access_permissions (user_module_access_id)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_9D8261DEFED90CCA ON user_module_access_permissions (permission_id)
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN user_module_access_permissions.user_module_access_id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN user_module_access_permissions.permission_id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE users (id UUID NOT NULL, default_company_id UUID DEFAULT NULL, first_name VARCHAR(255) NOT NULL, last_name VARCHAR(255) NOT NULL, email VARCHAR(255) NOT NULL, phone VARCHAR(20) DEFAULT NULL, job_title VARCHAR(255) DEFAULT NULL, username VARCHAR(255) NOT NULL, password VARCHAR(255) NOT NULL, address VARCHAR(255) DEFAULT NULL, birth_date TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, user_type VARCHAR(255) DEFAULT 'user' NOT NULL, profile_picture VARCHAR(255) DEFAULT NULL, is_active BOOLEAN DEFAULT true NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX UNIQ_1483A5E9E7927C74 ON users (email)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX UNIQ_1483A5E9444F97DD ON users (phone)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX UNIQ_1483A5E92A6AC51B ON users (job_title)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX UNIQ_1483A5E9F85E0677 ON users (username)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX UNIQ_1483A5E9C5659115 ON users (profile_picture)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_1483A5E9DFB84EB5 ON users (default_company_id)
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN users.id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN users.default_company_id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE user_departments (user_id UUID NOT NULL, department_id UUID NOT NULL, PRIMARY KEY(user_id, department_id))
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_BFB57141A76ED395 ON user_departments (user_id)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_BFB57141AE80F5DF ON user_departments (department_id)
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN user_departments.user_id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN user_departments.department_id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE user_authorized_companies (user_id UUID NOT NULL, company_id UUID NOT NULL, PRIMARY KEY(user_id, company_id))
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_2D198243A76ED395 ON user_authorized_companies (user_id)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_2D198243979B1AD6 ON user_authorized_companies (company_id)
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN user_authorized_companies.user_id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN user_authorized_companies.company_id IS '(DC2Type:uuid)'
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE messenger_messages (id BIGSERIAL NOT NULL, body TEXT NOT NULL, headers TEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, available_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, delivered_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_75EA56E0FB7336F0 ON messenger_messages (queue_name)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_75EA56E0E3BD61CE ON messenger_messages (available_at)
        SQL);
        $this->addSql(<<<'SQL'
            CREATE INDEX IDX_75EA56E016BA31DB ON messenger_messages (delivered_at)
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN messenger_messages.created_at IS '(DC2Type:datetime_immutable)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN messenger_messages.available_at IS '(DC2Type:datetime_immutable)'
        SQL);
        $this->addSql(<<<'SQL'
            COMMENT ON COLUMN messenger_messages.delivered_at IS '(DC2Type:datetime_immutable)'
        SQL);
        $this->addSql(<<<'SQL'
            CREATE OR REPLACE FUNCTION notify_messenger_messages() RETURNS TRIGGER AS $$
                BEGIN
                    PERFORM pg_notify('messenger_messages', NEW.queue_name::text);
                    RETURN NEW;
                END;
            $$ LANGUAGE plpgsql;
        SQL);
        $this->addSql(<<<'SQL'
            DROP TRIGGER IF EXISTS notify_trigger ON messenger_messages;
        SQL);
        $this->addSql(<<<'SQL'
            CREATE TRIGGER notify_trigger AFTER INSERT OR UPDATE ON messenger_messages FOR EACH ROW EXECUTE PROCEDURE notify_messenger_messages();
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE "departments" ADD CONSTRAINT FK_16AEB8D4783E3463 FOREIGN KEY (manager_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE "departments" ADD CONSTRAINT FK_16AEB8D4DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE "departments" ADD CONSTRAINT FK_16AEB8D416FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE "departments" ADD CONSTRAINT FK_16AEB8D4979B1AD6 FOREIGN KEY (company_id) REFERENCES "companies" (id) NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE logs ADD CONSTRAINT FK_F08FC65CDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE logs ADD CONSTRAINT FK_F08FC65C16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE logs ADD CONSTRAINT FK_F08FC65C979B1AD6 FOREIGN KEY (company_id) REFERENCES "companies" (id) NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE "notes" ADD CONSTRAINT FK_11BA68CDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE "notes" ADD CONSTRAINT FK_11BA68C16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE "notes" ADD CONSTRAINT FK_11BA68C979B1AD6 FOREIGN KEY (company_id) REFERENCES "companies" (id) NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE permissions ADD CONSTRAINT FK_2DEDCC6FAFC2B591 FOREIGN KEY (module_id) REFERENCES modules (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE roles ADD CONSTRAINT FK_B63E2EC7AFC2B591 FOREIGN KEY (module_id) REFERENCES modules (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE role_permissions ADD CONSTRAINT FK_1FBA94E6D60322AC FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE role_permissions ADD CONSTRAINT FK_1FBA94E6FED90CCA FOREIGN KEY (permission_id) REFERENCES permissions (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_module_access ADD CONSTRAINT FK_42E4C62BA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_module_access ADD CONSTRAINT FK_42E4C62BAFC2B591 FOREIGN KEY (module_id) REFERENCES modules (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_module_access ADD CONSTRAINT FK_42E4C62BDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_module_access ADD CONSTRAINT FK_42E4C62B16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_module_access ADD CONSTRAINT FK_42E4C62B979B1AD6 FOREIGN KEY (company_id) REFERENCES "companies" (id) NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_module_access_roles ADD CONSTRAINT FK_1D3BA514689E3ADA FOREIGN KEY (user_module_access_id) REFERENCES user_module_access (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_module_access_roles ADD CONSTRAINT FK_1D3BA514D60322AC FOREIGN KEY (role_id) REFERENCES roles (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_module_access_permissions ADD CONSTRAINT FK_9D8261DE689E3ADA FOREIGN KEY (user_module_access_id) REFERENCES user_module_access (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_module_access_permissions ADD CONSTRAINT FK_9D8261DEFED90CCA FOREIGN KEY (permission_id) REFERENCES permissions (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE users ADD CONSTRAINT FK_1483A5E9DFB84EB5 FOREIGN KEY (default_company_id) REFERENCES "companies" (id) NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_departments ADD CONSTRAINT FK_BFB57141A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_departments ADD CONSTRAINT FK_BFB57141AE80F5DF FOREIGN KEY (department_id) REFERENCES "departments" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_authorized_companies ADD CONSTRAINT FK_2D198243A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_authorized_companies ADD CONSTRAINT FK_2D198243979B1AD6 FOREIGN KEY (company_id) REFERENCES "companies" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
        SQL);
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql(<<<'SQL'
            CREATE SCHEMA public
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE "departments" DROP CONSTRAINT FK_16AEB8D4783E3463
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE "departments" DROP CONSTRAINT FK_16AEB8D4DE12AB56
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE "departments" DROP CONSTRAINT FK_16AEB8D416FE72E1
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE "departments" DROP CONSTRAINT FK_16AEB8D4979B1AD6
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE logs DROP CONSTRAINT FK_F08FC65CDE12AB56
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE logs DROP CONSTRAINT FK_F08FC65C16FE72E1
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE logs DROP CONSTRAINT FK_F08FC65C979B1AD6
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE "notes" DROP CONSTRAINT FK_11BA68CDE12AB56
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE "notes" DROP CONSTRAINT FK_11BA68C16FE72E1
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE "notes" DROP CONSTRAINT FK_11BA68C979B1AD6
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE permissions DROP CONSTRAINT FK_2DEDCC6FAFC2B591
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE roles DROP CONSTRAINT FK_B63E2EC7AFC2B591
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE role_permissions DROP CONSTRAINT FK_1FBA94E6D60322AC
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE role_permissions DROP CONSTRAINT FK_1FBA94E6FED90CCA
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_module_access DROP CONSTRAINT FK_42E4C62BA76ED395
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_module_access DROP CONSTRAINT FK_42E4C62BAFC2B591
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_module_access DROP CONSTRAINT FK_42E4C62BDE12AB56
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_module_access DROP CONSTRAINT FK_42E4C62B16FE72E1
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_module_access DROP CONSTRAINT FK_42E4C62B979B1AD6
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_module_access_roles DROP CONSTRAINT FK_1D3BA514689E3ADA
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_module_access_roles DROP CONSTRAINT FK_1D3BA514D60322AC
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_module_access_permissions DROP CONSTRAINT FK_9D8261DE689E3ADA
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_module_access_permissions DROP CONSTRAINT FK_9D8261DEFED90CCA
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE users DROP CONSTRAINT FK_1483A5E9DFB84EB5
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_departments DROP CONSTRAINT FK_BFB57141A76ED395
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_departments DROP CONSTRAINT FK_BFB57141AE80F5DF
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_authorized_companies DROP CONSTRAINT FK_2D198243A76ED395
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE user_authorized_companies DROP CONSTRAINT FK_2D198243979B1AD6
        SQL);
        $this->addSql(<<<'SQL'
            DROP TABLE "companies"
        SQL);
        $this->addSql(<<<'SQL'
            DROP TABLE "departments"
        SQL);
        $this->addSql(<<<'SQL'
            DROP TABLE logs
        SQL);
        $this->addSql(<<<'SQL'
            DROP TABLE modules
        SQL);
        $this->addSql(<<<'SQL'
            DROP TABLE "notes"
        SQL);
        $this->addSql(<<<'SQL'
            DROP TABLE permissions
        SQL);
        $this->addSql(<<<'SQL'
            DROP TABLE roles
        SQL);
        $this->addSql(<<<'SQL'
            DROP TABLE role_permissions
        SQL);
        $this->addSql(<<<'SQL'
            DROP TABLE user_module_access
        SQL);
        $this->addSql(<<<'SQL'
            DROP TABLE user_module_access_roles
        SQL);
        $this->addSql(<<<'SQL'
            DROP TABLE user_module_access_permissions
        SQL);
        $this->addSql(<<<'SQL'
            DROP TABLE users
        SQL);
        $this->addSql(<<<'SQL'
            DROP TABLE user_departments
        SQL);
        $this->addSql(<<<'SQL'
            DROP TABLE user_authorized_companies
        SQL);
        $this->addSql(<<<'SQL'
            DROP TABLE messenger_messages
        SQL);
    }
}
