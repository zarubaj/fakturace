<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Migrace dokladů z jiného systému: dávky importu (document_import), vazba dokladu na dávku a původní soubor
 * (ISDOC …, stored_file.kind = import_source).
 */
final class Version20261108074853 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Import dokladů (migrace ISDOC): dávky importu a původní soubory dokladů';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE document_import (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, direction ENUM(\'issued\', \'received\') NOT NULL, format VARCHAR(20) NOT NULL, filename VARCHAR(255) NOT NULL, document_count INT UNSIGNED NOT NULL, imported_count INT UNSIGNED NOT NULL, duplicate_count INT UNSIGNED NOT NULL, failed_count INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, company_id BIGINT UNSIGNED NOT NULL, created_by_id BIGINT UNSIGNED DEFAULT NULL, INDEX IDX_232C7F7B979B1AD68B8E8428 (company_id, created_at), INDEX IDX_232C7F7B979B1AD6 (company_id), INDEX IDX_232C7F7BB03A8386 (created_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('ALTER TABLE document_import ADD CONSTRAINT FK_232C7F7B979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE document_import ADD CONSTRAINT FK_232C7F7BB03A8386 FOREIGN KEY (created_by_id) REFERENCES user (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE document ADD import_id BIGINT UNSIGNED DEFAULT NULL, ADD source_file_id BIGINT UNSIGNED DEFAULT NULL');
		$this->addSql('ALTER TABLE document ADD CONSTRAINT FK_D8698A76B6A263D9 FOREIGN KEY (import_id) REFERENCES document_import (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE document ADD CONSTRAINT FK_D8698A76DA14C104 FOREIGN KEY (source_file_id) REFERENCES stored_file (id) ON DELETE SET NULL');
		$this->addSql('CREATE INDEX IDX_D8698A76B6A263D9 ON document (import_id)');
		$this->addSql('CREATE INDEX IDX_D8698A76DA14C104 ON document (source_file_id)');
		$this->addSql('ALTER TABLE stored_file CHANGE kind kind ENUM(\'invoice_pdf\', \'logo\', \'attachment\', \'import_source\') NOT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE document DROP FOREIGN KEY FK_D8698A76B6A263D9');
		$this->addSql('ALTER TABLE document DROP FOREIGN KEY FK_D8698A76DA14C104');
		$this->addSql('DROP INDEX IDX_D8698A76B6A263D9 ON document');
		$this->addSql('DROP INDEX IDX_D8698A76DA14C104 ON document');
		$this->addSql('ALTER TABLE document DROP import_id, DROP source_file_id');
		$this->addSql('ALTER TABLE document_import DROP FOREIGN KEY FK_232C7F7B979B1AD6');
		$this->addSql('ALTER TABLE document_import DROP FOREIGN KEY FK_232C7F7BB03A8386');
		$this->addSql('DROP TABLE document_import');
		$this->addSql("DELETE FROM stored_file WHERE kind = 'import_source'");
		$this->addSql('ALTER TABLE stored_file CHANGE kind kind ENUM(\'invoice_pdf\', \'logo\', \'attachment\') NOT NULL');
	}
}
