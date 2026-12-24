<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ostatní platby a pravidla plateb: zařazení bankovního pohybu bez dokladu do kategorie (category_id, note,
 * payment_rule_id, protipohyb převodu counterpart_transaction_id) a tabulka payment_rule.
 */
final class Version20261108141810 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Zařazení pohybů do kategorií, pravidla plateb';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE payment_rule (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, name VARCHAR(100) NOT NULL, priority INT DEFAULT 0 NOT NULL, direction ENUM(\'in\', \'out\', \'any\') DEFAULT \'any\' NOT NULL, counterparty_account VARCHAR(40) DEFAULT NULL, counterparty_bank_code CHAR(4) DEFAULT NULL, variable_symbol VARCHAR(10) DEFAULT NULL, specific_symbol VARCHAR(10) DEFAULT NULL, constant_symbol VARCHAR(10) DEFAULT NULL, message_contains VARCHAR(100) DEFAULT NULL, amount_from NUMERIC(15, 2) DEFAULT NULL, amount_to NUMERIC(15, 2) DEFAULT NULL, note VARCHAR(255) DEFAULT \'\' NOT NULL, active TINYINT DEFAULT 1 NOT NULL, last_applied_at DATETIME DEFAULT NULL, applied_count INT UNSIGNED DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, company_id BIGINT UNSIGNED NOT NULL, bank_account_id BIGINT UNSIGNED DEFAULT NULL, category_id BIGINT UNSIGNED NOT NULL, INDEX IDX_675B3BB8979B1AD64B1EFC0262A6DC27 (company_id, active, priority), INDEX IDX_675B3BB8979B1AD6 (company_id), INDEX IDX_675B3BB812CB990C (bank_account_id), INDEX IDX_675B3BB812469DE2 (category_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('ALTER TABLE payment_rule ADD CONSTRAINT FK_675B3BB8979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE payment_rule ADD CONSTRAINT FK_675B3BB812CB990C FOREIGN KEY (bank_account_id) REFERENCES bank_account (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE payment_rule ADD CONSTRAINT FK_675B3BB812469DE2 FOREIGN KEY (category_id) REFERENCES finance_category (id) ON DELETE RESTRICT');
		$this->addSql('ALTER TABLE bank_transaction ADD note VARCHAR(255) DEFAULT NULL, ADD category_id BIGINT UNSIGNED DEFAULT NULL, ADD payment_rule_id BIGINT UNSIGNED DEFAULT NULL, ADD counterpart_transaction_id BIGINT UNSIGNED DEFAULT NULL');
		$this->addSql('ALTER TABLE bank_transaction ADD CONSTRAINT FK_50BCB3AE12469DE2 FOREIGN KEY (category_id) REFERENCES finance_category (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE bank_transaction ADD CONSTRAINT FK_50BCB3AE6D070DBB FOREIGN KEY (payment_rule_id) REFERENCES payment_rule (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE bank_transaction ADD CONSTRAINT FK_50BCB3AEE991DB2B FOREIGN KEY (counterpart_transaction_id) REFERENCES bank_transaction (id) ON DELETE SET NULL');
		$this->addSql('CREATE INDEX IDX_50BCB3AE12469DE2 ON bank_transaction (category_id)');
		$this->addSql('CREATE INDEX IDX_50BCB3AE6D070DBB ON bank_transaction (payment_rule_id)');
		$this->addSql('CREATE INDEX IDX_50BCB3AEE991DB2B ON bank_transaction (counterpart_transaction_id)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE payment_rule DROP FOREIGN KEY FK_675B3BB8979B1AD6');
		$this->addSql('ALTER TABLE payment_rule DROP FOREIGN KEY FK_675B3BB812CB990C');
		$this->addSql('ALTER TABLE payment_rule DROP FOREIGN KEY FK_675B3BB812469DE2');
		$this->addSql('DROP TABLE payment_rule');
		$this->addSql('ALTER TABLE bank_transaction DROP FOREIGN KEY FK_50BCB3AE12469DE2');
		$this->addSql('ALTER TABLE bank_transaction DROP FOREIGN KEY FK_50BCB3AE6D070DBB');
		$this->addSql('ALTER TABLE bank_transaction DROP FOREIGN KEY FK_50BCB3AEE991DB2B');
		$this->addSql('DROP INDEX IDX_50BCB3AE12469DE2 ON bank_transaction');
		$this->addSql('DROP INDEX IDX_50BCB3AE6D070DBB ON bank_transaction');
		$this->addSql('DROP INDEX IDX_50BCB3AEE991DB2B ON bank_transaction');
		$this->addSql('ALTER TABLE bank_transaction DROP note, DROP category_id, DROP payment_rule_id, DROP counterpart_transaction_id');
	}
}
