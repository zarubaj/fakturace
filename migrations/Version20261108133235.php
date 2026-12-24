<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Přijaté doklady jako document se směrem received: číslo dodavatele, datum přijetí, údaje k odpočtu DPH
 * (jen uložené), ceny s DPH, částka podle dokladu dodavatele; směr číselné řady a řada PF ({YY}21{NNNNNN})
 * pro stávající firmy.
 */
final class Version20261108133235 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Přijaté doklady: sloupce dokladu, směr číselné řady, řada PF';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE document ADD direction ENUM(\'issued\', \'received\') DEFAULT \'issued\' NOT NULL, ADD supplier_number VARCHAR(50) DEFAULT NULL, ADD received_at DATE DEFAULT NULL, ADD vat_deductible TINYINT DEFAULT 1 NOT NULL, ADD vat_deduction_ratio SMALLINT UNSIGNED DEFAULT 100 NOT NULL, ADD vat_deduction_period VARCHAR(7) DEFAULT NULL, ADD tax_deductible TINYINT DEFAULT NULL, ADD prices_include_vat TINYINT DEFAULT 0 NOT NULL, ADD declared_total NUMERIC(15, 2) DEFAULT NULL');
		$this->addSql('CREATE INDEX IDX_D8698A76979B1AD63E4AD1B37B00651CF279FFB6 ON document (company_id, direction, status, issue_date)');
		$this->addSql('ALTER TABLE number_series ADD direction ENUM(\'issued\', \'received\') DEFAULT \'issued\' NOT NULL');
		$this->addSql("INSERT INTO number_series (company_id, document_type, direction, code, name, format, reset_period, is_default, active, created_at, updated_at)
			SELECT c.id, 'invoice', 'received', 'PF', 'Přijaté doklady', '{YY}21{NNNNNN}', 'year', 1, 1, NOW(), NOW()
			FROM company c WHERE NOT EXISTS (SELECT 1 FROM number_series s WHERE s.company_id = c.id AND s.code = 'PF')");
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP INDEX IDX_D8698A76979B1AD63E4AD1B37B00651CF279FFB6 ON document');
		$this->addSql('ALTER TABLE document DROP direction, DROP supplier_number, DROP received_at, DROP vat_deductible, DROP vat_deduction_ratio, DROP vat_deduction_period, DROP tax_deductible, DROP prices_include_vat, DROP declared_total');
		$this->addSql("DELETE FROM number_series WHERE direction = 'received'");
		$this->addSql('ALTER TABLE number_series DROP direction');
	}
}
