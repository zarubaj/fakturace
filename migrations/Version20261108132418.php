<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Bankovní účty kontaktu (contact_bank_account – více účtů, výchozí pro příkaz / QR, kandidáti párování podle
 * protiúčtu) a typ účtu firmy bank / cash (pokladna bez čísla účtu – zatím jen model).
 */
final class Version20261108132418 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Bankovní účty kontaktu, typ účtu firmy (banka / pokladna)';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE contact_bank_account (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, account_number VARCHAR(40) DEFAULT NULL, bank_code CHAR(4) DEFAULT NULL, iban VARCHAR(34) DEFAULT NULL, bic VARCHAR(11) DEFAULT NULL, is_default TINYINT DEFAULT 0 NOT NULL, note VARCHAR(255) DEFAULT \'\' NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, contact_id BIGINT UNSIGNED NOT NULL, INDEX IDX_7F150C3EB1A4D127DD756216 (account_number, bank_code), INDEX IDX_7F150C3EFAD56E62 (iban), INDEX IDX_7F150C3EE7A1254A (contact_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('ALTER TABLE contact_bank_account ADD CONSTRAINT FK_7F150C3EE7A1254A FOREIGN KEY (contact_id) REFERENCES contact (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE bank_account ADD type ENUM(\'bank\', \'cash\') DEFAULT \'bank\' NOT NULL, CHANGE account_number account_number VARCHAR(20) DEFAULT NULL, CHANGE bank_code bank_code CHAR(4) DEFAULT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE contact_bank_account DROP FOREIGN KEY FK_7F150C3EE7A1254A');
		$this->addSql('DROP TABLE contact_bank_account');
		$this->addSql('ALTER TABLE bank_account DROP type, CHANGE account_number account_number VARCHAR(20) NOT NULL, CHANGE bank_code bank_code CHAR(4) NOT NULL');
	}
}
