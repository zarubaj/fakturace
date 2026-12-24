<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Registrace k DPH jako intervaly od–do: tabulka
 * company_vat_registration, převod příznaků firmy (plátce od vat_payer_since, jinak od založení firmy) a jejich zrušení.
 */
final class Version20261108221320 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Registrace k DPH (company_vat_registration) místo příznaků firmy';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE company_vat_registration (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, status ENUM(\'payer\', \'identified\') NOT NULL, valid_from DATE NOT NULL, valid_to DATE DEFAULT NULL, dic VARCHAR(14) NOT NULL, tax_period ENUM(\'month\', \'quarter\') DEFAULT NULL, note LONGTEXT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, company_id BIGINT UNSIGNED NOT NULL, created_by_id BIGINT UNSIGNED DEFAULT NULL, INDEX IDX_71364CCA979B1AD67BD7DFB6 (company_id, valid_from), INDEX IDX_71364CCA979B1AD6 (company_id), INDEX IDX_71364CCAB03A8386 (created_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('ALTER TABLE company_vat_registration ADD CONSTRAINT FK_71364CCA979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE company_vat_registration ADD CONSTRAINT FK_71364CCAB03A8386 FOREIGN KEY (created_by_id) REFERENCES user (id) ON DELETE SET NULL');
		// původní příznaky na firmě → trvající interval; DIČ z firmy, jinak CZ + IČO
		$this->addSql("INSERT INTO company_vat_registration (company_id, status, valid_from, valid_to, dic, tax_period, note, created_at, updated_at)
			SELECT id, IF(vat_payer = 1, 'payer', 'identified'), COALESCE(vat_payer_since, DATE(created_at)), NULL,
				COALESCE(dic, CONCAT('CZ', COALESCE(ico, ''))), IF(vat_payer = 1, 'month', NULL), 'Převedeno z nastavení firmy', NOW(), NOW()
			FROM company WHERE vat_payer = 1 OR vat_identified_person = 1");
		$this->addSql('ALTER TABLE company DROP vat_payer, DROP vat_identified_person, DROP vat_payer_since');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE company ADD vat_payer TINYINT DEFAULT 0 NOT NULL, ADD vat_identified_person TINYINT DEFAULT 0 NOT NULL, ADD vat_payer_since DATE DEFAULT NULL');
		$this->addSql("UPDATE company c JOIN company_vat_registration r ON r.company_id = c.id AND r.valid_from <= CURDATE() AND (r.valid_to IS NULL OR r.valid_to >= CURDATE())
			SET c.vat_payer = r.status = 'payer', c.vat_identified_person = r.status = 'identified', c.vat_payer_since = IF(r.status = 'payer', r.valid_from, NULL)");
		$this->addSql('ALTER TABLE company_vat_registration DROP FOREIGN KEY FK_71364CCA979B1AD6');
		$this->addSql('ALTER TABLE company_vat_registration DROP FOREIGN KEY FK_71364CCAB03A8386');
		$this->addSql('DROP TABLE company_vat_registration');
	}
}
