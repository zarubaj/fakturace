<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Pravidelné doklady: šablona s položkami a plánem, vazba dokladu na šablonu
 * s unikátním obdobím (idempotence plánovače).
 */
final class Version20261108192702 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Pravidelné doklady: šablony, položky, vazba dokladu';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE recurring_document (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, name VARCHAR(255) NOT NULL, output_type ENUM(\'invoice\', \'proforma\') NOT NULL, currency CHAR(3) NOT NULL, due_days SMALLINT UNSIGNED NOT NULL, note_before LONGTEXT NOT NULL, note_footer LONGTEXT NOT NULL, tags JSON NOT NULL, constant_symbol VARCHAR(10) DEFAULT NULL, specific_symbol VARCHAR(10) DEFAULT NULL, interval_unit ENUM(\'month\', \'year\') NOT NULL, interval_count SMALLINT UNSIGNED NOT NULL, starts_on DATE NOT NULL, ends_on DATE DEFAULT NULL, max_occurrences INT UNSIGNED DEFAULT NULL, issue_offset_days SMALLINT UNSIGNED NOT NULL, bill_in_arrears TINYINT NOT NULL, issue_mode ENUM(\'draft\', \'issue\', \'issue_and_send\') NOT NULL, period_index INT UNSIGNED DEFAULT 0 NOT NULL, occurrences INT UNSIGNED DEFAULT 0 NOT NULL, next_issue_on DATE DEFAULT NULL, active TINYINT NOT NULL, last_run_at DATETIME DEFAULT NULL, last_error LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, company_id BIGINT UNSIGNED NOT NULL, contact_id BIGINT UNSIGNED NOT NULL, number_series_id BIGINT UNSIGNED DEFAULT NULL, bank_account_id BIGINT UNSIGNED DEFAULT NULL, payment_method_id BIGINT UNSIGNED DEFAULT NULL, category_id BIGINT UNSIGNED DEFAULT NULL, created_by_id BIGINT UNSIGNED DEFAULT NULL, INDEX IDX_4CD547674B1EFC02D0EFA7FA (active, next_issue_on), INDEX IDX_4CD54767979B1AD6 (company_id), INDEX IDX_4CD54767E7A1254A (contact_id), INDEX IDX_4CD547677FFACCE4 (number_series_id), INDEX IDX_4CD5476712CB990C (bank_account_id), INDEX IDX_4CD547675AA1164F (payment_method_id), INDEX IDX_4CD5476712469DE2 (category_id), INDEX IDX_4CD54767B03A8386 (created_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE recurring_document_item (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, position SMALLINT UNSIGNED NOT NULL, name VARCHAR(255) NOT NULL, quantity NUMERIC(12, 3) NOT NULL, unit_code VARCHAR(10) NOT NULL, unit_price NUMERIC(15, 2) NOT NULL, recurring_document_id BIGINT UNSIGNED NOT NULL, category_id BIGINT UNSIGNED DEFAULT NULL, INDEX IDX_B861690E6258E740 (recurring_document_id), INDEX IDX_B861690E12469DE2 (category_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('ALTER TABLE recurring_document ADD CONSTRAINT FK_4CD54767979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE recurring_document ADD CONSTRAINT FK_4CD54767E7A1254A FOREIGN KEY (contact_id) REFERENCES contact (id) ON DELETE RESTRICT');
		$this->addSql('ALTER TABLE recurring_document ADD CONSTRAINT FK_4CD547677FFACCE4 FOREIGN KEY (number_series_id) REFERENCES number_series (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE recurring_document ADD CONSTRAINT FK_4CD5476712CB990C FOREIGN KEY (bank_account_id) REFERENCES bank_account (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE recurring_document ADD CONSTRAINT FK_4CD547675AA1164F FOREIGN KEY (payment_method_id) REFERENCES payment_method (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE recurring_document ADD CONSTRAINT FK_4CD5476712469DE2 FOREIGN KEY (category_id) REFERENCES finance_category (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE recurring_document ADD CONSTRAINT FK_4CD54767B03A8386 FOREIGN KEY (created_by_id) REFERENCES user (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE recurring_document_item ADD CONSTRAINT FK_B861690E6258E740 FOREIGN KEY (recurring_document_id) REFERENCES recurring_document (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE recurring_document_item ADD CONSTRAINT FK_B861690E12469DE2 FOREIGN KEY (category_id) REFERENCES finance_category (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE document ADD recurring_document_id BIGINT UNSIGNED DEFAULT NULL');
		$this->addSql('ALTER TABLE document ADD CONSTRAINT FK_D8698A766258E740 FOREIGN KEY (recurring_document_id) REFERENCES recurring_document (id) ON DELETE SET NULL');
		$this->addSql('CREATE UNIQUE INDEX uniq_document_recurring_period ON document (recurring_document_id, period_from)');
		$this->addSql('CREATE INDEX IDX_D8698A766258E740 ON document (recurring_document_id)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE document DROP FOREIGN KEY FK_D8698A766258E740');
		$this->addSql('DROP INDEX uniq_document_recurring_period ON document');
		$this->addSql('DROP INDEX IDX_D8698A766258E740 ON document');
		$this->addSql('ALTER TABLE document DROP recurring_document_id');
		$this->addSql('ALTER TABLE recurring_document DROP FOREIGN KEY FK_4CD54767979B1AD6');
		$this->addSql('ALTER TABLE recurring_document DROP FOREIGN KEY FK_4CD54767E7A1254A');
		$this->addSql('ALTER TABLE recurring_document DROP FOREIGN KEY FK_4CD547677FFACCE4');
		$this->addSql('ALTER TABLE recurring_document DROP FOREIGN KEY FK_4CD5476712CB990C');
		$this->addSql('ALTER TABLE recurring_document DROP FOREIGN KEY FK_4CD547675AA1164F');
		$this->addSql('ALTER TABLE recurring_document DROP FOREIGN KEY FK_4CD5476712469DE2');
		$this->addSql('ALTER TABLE recurring_document DROP FOREIGN KEY FK_4CD54767B03A8386');
		$this->addSql('ALTER TABLE recurring_document_item DROP FOREIGN KEY FK_B861690E6258E740');
		$this->addSql('ALTER TABLE recurring_document_item DROP FOREIGN KEY FK_B861690E12469DE2');
		$this->addSql('DROP TABLE recurring_document');
		$this->addSql('DROP TABLE recurring_document_item');
	}
}
