<?php

declare(strict_types=1);

namespace App\Modules\Documents\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Documents : dossiers, documents, versions et liens de partage (tables doc_*).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261111170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Documents : dossiers, documents, versions et liens de partage (tables doc_*).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE doc_folders (id UUID NOT NULL, parent_id UUID DEFAULT NULL, owner_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, name VARCHAR(120) NOT NULL, description VARCHAR(255) DEFAULT NULL, private BOOLEAN NOT NULL, system_key VARCHAR(40) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_21D55BD1727ACA70 ON doc_folders (parent_id)');
        $this->addSql('CREATE INDEX IDX_21D55BD17E3C61F9 ON doc_folders (owner_id)');
        $this->addSql('CREATE INDEX IDX_21D55BD1DE12AB56 ON doc_folders (created_by)');
        $this->addSql('CREATE INDEX IDX_21D55BD116FE72E1 ON doc_folders (updated_by)');
        $this->addSql('CREATE INDEX IDX_21D55BD1979B1AD6 ON doc_folders (company_id)');
        $this->addSql('CREATE INDEX idx_doc_folder_parent ON doc_folders (company_id, parent_id)');
        $this->addSql('COMMENT ON COLUMN doc_folders.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN doc_folders.parent_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN doc_folders.owner_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN doc_folders.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN doc_folders.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN doc_folders.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('CREATE TABLE doc_share_links (id UUID NOT NULL, document_id UUID NOT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, token_hash VARCHAR(64) NOT NULL, expires_at DATE NOT NULL, revoked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, downloads INT NOT NULL, last_download_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, note VARCHAR(120) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_B65974CB3BC57DA ON doc_share_links (token_hash)');
        $this->addSql('CREATE INDEX IDX_B65974CC33F7837 ON doc_share_links (document_id)');
        $this->addSql('CREATE INDEX IDX_B65974CDE12AB56 ON doc_share_links (created_by)');
        $this->addSql('CREATE INDEX IDX_B65974C16FE72E1 ON doc_share_links (updated_by)');
        $this->addSql('COMMENT ON COLUMN doc_share_links.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN doc_share_links.document_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN doc_share_links.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN doc_share_links.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN doc_share_links.expires_at IS \'(DC2Type:date_immutable)\'');
        $this->addSql('COMMENT ON COLUMN doc_share_links.revoked_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN doc_share_links.last_download_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE doc_documents (id UUID NOT NULL, folder_id UUID NOT NULL, owner_id UUID DEFAULT NULL, created_by UUID DEFAULT NULL, updated_by UUID DEFAULT NULL, company_id UUID DEFAULT NULL, name VARCHAR(200) NOT NULL, description TEXT DEFAULT NULL, tags JSON NOT NULL, tag_index VARCHAR(600) NOT NULL, mime_type VARCHAR(120) NOT NULL, size BIGINT NOT NULL, version_count INT NOT NULL, archived BOOLEAN NOT NULL, record_key VARCHAR(80) DEFAULT NULL, record_id VARCHAR(36) DEFAULT NULL, record_label VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_5E684EE9162CB942 ON doc_documents (folder_id)');
        $this->addSql('CREATE INDEX IDX_5E684EE97E3C61F9 ON doc_documents (owner_id)');
        $this->addSql('CREATE INDEX IDX_5E684EE9DE12AB56 ON doc_documents (created_by)');
        $this->addSql('CREATE INDEX IDX_5E684EE916FE72E1 ON doc_documents (updated_by)');
        $this->addSql('CREATE INDEX IDX_5E684EE9979B1AD6 ON doc_documents (company_id)');
        $this->addSql('CREATE INDEX idx_doc_document_folder ON doc_documents (company_id, folder_id, archived)');
        $this->addSql('CREATE INDEX idx_doc_document_record ON doc_documents (record_key, record_id)');
        $this->addSql('COMMENT ON COLUMN doc_documents.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN doc_documents.folder_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN doc_documents.owner_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN doc_documents.created_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN doc_documents.updated_by IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN doc_documents.company_id IS \'(DC2Type:uuid)\'');
        $this->addSql('CREATE TABLE doc_versions (id UUID NOT NULL, document_id UUID NOT NULL, uploaded_by_id UUID DEFAULT NULL, number INT NOT NULL, file_name VARCHAR(200) NOT NULL, mime_type VARCHAR(120) NOT NULL, size BIGINT NOT NULL, path VARCHAR(255) NOT NULL, sha256 VARCHAR(64) NOT NULL, comment VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_78685D89C33F7837 ON doc_versions (document_id)');
        $this->addSql('CREATE INDEX IDX_78685D89A2B28FE8 ON doc_versions (uploaded_by_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_doc_version ON doc_versions (document_id, number)');
        $this->addSql('COMMENT ON COLUMN doc_versions.id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN doc_versions.document_id IS \'(DC2Type:uuid)\'');
        $this->addSql('COMMENT ON COLUMN doc_versions.uploaded_by_id IS \'(DC2Type:uuid)\'');
        $this->addSql('ALTER TABLE doc_folders ADD CONSTRAINT FK_21D55BD1727ACA70 FOREIGN KEY (parent_id) REFERENCES doc_folders (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE doc_folders ADD CONSTRAINT FK_21D55BD17E3C61F9 FOREIGN KEY (owner_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE doc_folders ADD CONSTRAINT FK_21D55BD1DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE doc_folders ADD CONSTRAINT FK_21D55BD116FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE doc_folders ADD CONSTRAINT FK_21D55BD1979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE doc_share_links ADD CONSTRAINT FK_B65974CC33F7837 FOREIGN KEY (document_id) REFERENCES doc_documents (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE doc_share_links ADD CONSTRAINT FK_B65974CDE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE doc_share_links ADD CONSTRAINT FK_B65974C16FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE doc_documents ADD CONSTRAINT FK_5E684EE9162CB942 FOREIGN KEY (folder_id) REFERENCES doc_folders (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE doc_documents ADD CONSTRAINT FK_5E684EE97E3C61F9 FOREIGN KEY (owner_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE doc_documents ADD CONSTRAINT FK_5E684EE9DE12AB56 FOREIGN KEY (created_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE doc_documents ADD CONSTRAINT FK_5E684EE916FE72E1 FOREIGN KEY (updated_by) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE doc_documents ADD CONSTRAINT FK_5E684EE9979B1AD6 FOREIGN KEY (company_id) REFERENCES companies (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE doc_versions ADD CONSTRAINT FK_78685D89C33F7837 FOREIGN KEY (document_id) REFERENCES doc_documents (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE doc_versions ADD CONSTRAINT FK_78685D89A2B28FE8 FOREIGN KEY (uploaded_by_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE doc_share_links');
        $this->addSql('DROP TABLE doc_versions');
        $this->addSql('DROP TABLE doc_documents');
        $this->addSql('DROP TABLE doc_folders');
    }
}
