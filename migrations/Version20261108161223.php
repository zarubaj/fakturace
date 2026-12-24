<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Ochrana před opakovaným odesláním stejného e-mailu: tabulka mail_fingerprint (otisk zprávy a čas odeslání). */
final class Version20261108161223 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Otisky odeslaných e-mailů (duplicity)';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE mail_fingerprint (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, fingerprint CHAR(64) NOT NULL, sent_at DATETIME NOT NULL, company_id BIGINT UNSIGNED NOT NULL, INDEX IDX_48D40897979B1AD6FC0B754A96E4F388 (company_id, fingerprint, sent_at), INDEX IDX_48D4089796E4F388 (sent_at), INDEX IDX_48D40897979B1AD6 (company_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('ALTER TABLE mail_fingerprint ADD CONSTRAINT FK_48D40897979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE CASCADE');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE mail_fingerprint DROP FOREIGN KEY FK_48D40897979B1AD6');
		$this->addSql('DROP TABLE mail_fingerprint');
	}
}
