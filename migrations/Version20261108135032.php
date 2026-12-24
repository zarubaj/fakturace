<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Přílohy dokladů (document_attachment – scan / originál přijatého dokladu, hlavní příloha pro náhled). */
final class Version20261108135032 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Přílohy dokladů';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE document_attachment (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, is_primary TINYINT DEFAULT 0 NOT NULL, sort_order INT DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, document_id BIGINT UNSIGNED NOT NULL, file_id BIGINT UNSIGNED NOT NULL, created_by_id BIGINT UNSIGNED DEFAULT NULL, INDEX IDX_D89C72EDC33F783745AFA4EA (document_id, sort_order), INDEX IDX_D89C72EDC33F7837 (document_id), INDEX IDX_D89C72ED93CB796C (file_id), INDEX IDX_D89C72EDB03A8386 (created_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('ALTER TABLE document_attachment ADD CONSTRAINT FK_D89C72EDC33F7837 FOREIGN KEY (document_id) REFERENCES document (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE document_attachment ADD CONSTRAINT FK_D89C72ED93CB796C FOREIGN KEY (file_id) REFERENCES stored_file (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE document_attachment ADD CONSTRAINT FK_D89C72EDB03A8386 FOREIGN KEY (created_by_id) REFERENCES user (id) ON DELETE SET NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE document_attachment DROP FOREIGN KEY FK_D89C72EDC33F7837');
		$this->addSql('ALTER TABLE document_attachment DROP FOREIGN KEY FK_D89C72ED93CB796C');
		$this->addSql('ALTER TABLE document_attachment DROP FOREIGN KEY FK_D89C72EDB03A8386');
		$this->addSql('DROP TABLE document_attachment');
	}
}
