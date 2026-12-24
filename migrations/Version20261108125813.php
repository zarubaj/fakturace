<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Kategorie příjmů a výdajů (finance_category, dvě úrovně skupina → kategorie), výchozí sada pro stávající firmy
 * a scopes expenses:read / expenses:write (přijaté doklady, kategorie, pravidla plateb, peněžní deník).
 */
final class Version20261108125813 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Kategorie příjmů a výdajů, výchozí sada pro stávající firmy, scopes expenses:*';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE finance_category (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, code VARCHAR(50) DEFAULT NULL, name VARCHAR(100) NOT NULL, direction ENUM(\'income\', \'expense\', \'both\') NOT NULL, tax_treatment ENUM(\'taxable\', \'non_taxable\', \'personal\', \'transfer\') NOT NULL, is_group TINYINT DEFAULT 0 NOT NULL, color VARCHAR(7) DEFAULT NULL, sort_order INT DEFAULT 0 NOT NULL, active TINYINT DEFAULT 1 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, company_id BIGINT UNSIGNED NOT NULL, parent_id BIGINT UNSIGNED DEFAULT NULL, INDEX IDX_D71AECDC979B1AD645AFA4EA (company_id, sort_order), UNIQUE INDEX UNIQ_D71AECDC979B1AD677153098 (company_id, code), INDEX IDX_D71AECDC979B1AD6 (company_id), INDEX IDX_D71AECDC727ACA70 (parent_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('ALTER TABLE finance_category ADD CONSTRAINT FK_D71AECDC979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE finance_category ADD CONSTRAINT FK_D71AECDC727ACA70 FOREIGN KEY (parent_id) REFERENCES finance_category (id) ON DELETE CASCADE');

		// výchozí sada (FinanceCategoryDefaults) pro firmy založené před zavedením kategorií
		$this->addSql("INSERT INTO finance_category (company_id, code, name, direction, tax_treatment, is_group, color, sort_order, active, created_at, updated_at)
			SELECT c.id, d.code, d.name, d.direction, d.tax_treatment, 0, d.color, d.sort_order, 1, NOW(), NOW()
			FROM company c CROSS JOIN (SELECT * FROM (VALUES
				ROW('services_sale', 'Prodej služeb', 'income', 'taxable', '#16a34a', 10),
				ROW('goods_sale', 'Prodej zboží', 'income', 'taxable', '#22c55e', 20),
				ROW('other_income', 'Ostatní příjmy', 'income', 'taxable', '#84cc16', 30),
				ROW('personal_deposit', 'Osobní vklad', 'income', 'personal', '#a3a3a3', 40),
				ROW('material', 'Materiál a zboží', 'expense', 'taxable', '#f97316', 50),
				ROW('software', 'Software a služby online', 'expense', 'taxable', '#6366f1', 60),
				ROW('overhead', 'Provozní režie', 'expense', 'taxable', '#0ea5e9', 70),
				ROW('travel', 'Cestovné a doprava', 'expense', 'taxable', '#14b8a6', 80),
				ROW('professional_services', 'Služby a subdodávky', 'expense', 'taxable', '#8b5cf6', 90),
				ROW('bank_fees', 'Bankovní poplatky', 'expense', 'taxable', '#64748b', 100),
				ROW('representation', 'Reprezentace', 'expense', 'non_taxable', '#ec4899', 110),
				ROW('assets', 'Pořízení majetku', 'expense', 'non_taxable', '#a16207', 120),
				ROW('insurance_social', 'Sociální pojištění OSVČ', 'expense', 'non_taxable', '#dc2626', 130),
				ROW('insurance_health', 'Zdravotní pojištění OSVČ', 'expense', 'non_taxable', '#e11d48', 140),
				ROW('income_tax', 'Daň z příjmů', 'expense', 'non_taxable', '#b91c1c', 150),
				ROW('vat_payment', 'DPH (platba / vratka)', 'both', 'non_taxable', '#9f1239', 160),
				ROW('personal_withdrawal', 'Osobní výběr', 'expense', 'personal', '#737373', 170),
				ROW('transfer', 'Převod mezi vlastními účty', 'both', 'transfer', '#525252', 180)
			) AS v (code, name, direction, tax_treatment, color, sort_order)) d");
		foreach (['expenses:read', 'expenses:write'] as $scope) {
			$this->addSql('INSERT INTO oauth_scope (identifier) VALUES (?)', [$scope]);
		}
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE finance_category DROP FOREIGN KEY FK_D71AECDC979B1AD6');
		$this->addSql('ALTER TABLE finance_category DROP FOREIGN KEY FK_D71AECDC727ACA70');
		$this->addSql('DROP TABLE finance_category');
		$this->addSql("DELETE FROM oauth_scope WHERE identifier IN ('expenses:read', 'expenses:write')");
	}
}
