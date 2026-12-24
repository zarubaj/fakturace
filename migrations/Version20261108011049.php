<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Modul Daňový přehled: daňový profil roku, ostatní příjmy, snapshoty uzavřených roků a OAuth scopes tax:read / tax:write.
 */
final class Version20261108011049 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Daňový přehled: profil roku, ostatní příjmy, snapshoty, scopes tax:*';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE tax_year_other_income (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, position SMALLINT UNSIGNED DEFAULT 0 NOT NULL, kind ENUM(\'employment_s6\', \'other_s10\') NOT NULL, label VARCHAR(255) NOT NULL, actual_to_date TINYINT DEFAULT 0 NOT NULL, income_amount NUMERIC(15, 2) NOT NULL, income_currency CHAR(3) NOT NULL, expenses_amount NUMERIC(15, 2) NOT NULL, expenses_currency CHAR(3) NOT NULL, withheld_tax_amount NUMERIC(15, 2) NOT NULL, withheld_tax_currency CHAR(3) NOT NULL, profile_id BIGINT UNSIGNED NOT NULL, INDEX IDX_CF32CB32CCFA12B8 (profile_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE tax_year_profile (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, year SMALLINT UNSIGNED NOT NULL, expense_method ENUM(\'flat_60\') DEFAULT \'flat_60\' NOT NULL, apply_taxpayer_credit TINYINT DEFAULT 1 NOT NULL, children_count SMALLINT UNSIGNED DEFAULT 0 NOT NULL, mortgage_contract_before_2021 TINYINT DEFAULT 0 NOT NULL, activity_months JSON NOT NULL, side_activity_reason VARCHAR(20) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, mortgage_interest_amount NUMERIC(15, 2) NOT NULL, mortgage_interest_currency CHAR(3) NOT NULL, retirement_dps_amount NUMERIC(15, 2) NOT NULL, retirement_dps_currency CHAR(3) NOT NULL, retirement_dip_life_amount NUMERIC(15, 2) NOT NULL, retirement_dip_life_currency CHAR(3) NOT NULL, company_id BIGINT UNSIGNED NOT NULL, updated_by_id BIGINT UNSIGNED DEFAULT NULL, UNIQUE INDEX UNIQ_3C8F4EE979B1AD6BB827337 (company_id, year), INDEX IDX_3C8F4EE979B1AD6 (company_id), INDEX IDX_3C8F4EE896DBBDE (updated_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE tax_year_snapshot (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, as_of DATE NOT NULL, is_closed TINYINT NOT NULL, input JSON NOT NULL, result JSON NOT NULL, rules_fingerprint CHAR(64) NOT NULL, parameters JSON NOT NULL, created_at DATETIME NOT NULL, profile_id BIGINT UNSIGNED NOT NULL, created_by_id BIGINT UNSIGNED DEFAULT NULL, INDEX IDX_FBC25885CCFA12B88B8E8428 (profile_id, created_at), INDEX IDX_FBC25885CCFA12B8 (profile_id), INDEX IDX_FBC25885B03A8386 (created_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('ALTER TABLE tax_year_other_income ADD CONSTRAINT FK_CF32CB32CCFA12B8 FOREIGN KEY (profile_id) REFERENCES tax_year_profile (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE tax_year_profile ADD CONSTRAINT FK_3C8F4EE979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE tax_year_profile ADD CONSTRAINT FK_3C8F4EE896DBBDE FOREIGN KEY (updated_by_id) REFERENCES user (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE tax_year_snapshot ADD CONSTRAINT FK_FBC25885CCFA12B8 FOREIGN KEY (profile_id) REFERENCES tax_year_profile (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE tax_year_snapshot ADD CONSTRAINT FK_FBC25885B03A8386 FOREIGN KEY (created_by_id) REFERENCES user (id) ON DELETE SET NULL');
		foreach (['tax:read', 'tax:write'] as $scope) {
			$this->addSql('INSERT INTO oauth_scope (identifier) VALUES (?)', [$scope]);
		}
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE tax_year_other_income DROP FOREIGN KEY FK_CF32CB32CCFA12B8');
		$this->addSql('ALTER TABLE tax_year_profile DROP FOREIGN KEY FK_3C8F4EE979B1AD6');
		$this->addSql('ALTER TABLE tax_year_profile DROP FOREIGN KEY FK_3C8F4EE896DBBDE');
		$this->addSql('ALTER TABLE tax_year_snapshot DROP FOREIGN KEY FK_FBC25885CCFA12B8');
		$this->addSql('ALTER TABLE tax_year_snapshot DROP FOREIGN KEY FK_FBC25885B03A8386');
		$this->addSql('DROP TABLE tax_year_other_income');
		$this->addSql('DROP TABLE tax_year_profile');
		$this->addSql('DROP TABLE tax_year_snapshot');
		$this->addSql("DELETE FROM oauth_scope WHERE identifier IN ('tax:read', 'tax:write')");
	}
}
