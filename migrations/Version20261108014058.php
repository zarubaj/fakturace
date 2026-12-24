<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Banka: importy výpisů (bank_statement_import), stav párování transakce a vazba na import, OAuth scopes bank:read / bank:write.
 */
final class Version20261108014058 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Banka: importy výpisů, stav párování transakcí, scopes bank:*';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE bank_statement_import (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, format VARCHAR(20) NOT NULL, filename VARCHAR(255) NOT NULL, sha256 CHAR(64) NOT NULL, statement_number VARCHAR(20) DEFAULT NULL, period_from DATE DEFAULT NULL, period_to DATE DEFAULT NULL, opening_balance NUMERIC(15, 2) DEFAULT NULL, closing_balance NUMERIC(15, 2) DEFAULT NULL, transaction_count INT UNSIGNED NOT NULL, imported_count INT UNSIGNED NOT NULL, duplicate_count INT UNSIGNED NOT NULL, matched_count INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, company_id BIGINT UNSIGNED NOT NULL, bank_account_id BIGINT UNSIGNED NOT NULL, created_by_id BIGINT UNSIGNED DEFAULT NULL, INDEX IDX_AD36638A979B1AD68B8E8428 (company_id, created_at), INDEX IDX_AD36638A979B1AD6 (company_id), INDEX IDX_AD36638A12CB990C (bank_account_id), INDEX IDX_AD36638AB03A8386 (created_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('ALTER TABLE bank_statement_import ADD CONSTRAINT FK_AD36638A979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE bank_statement_import ADD CONSTRAINT FK_AD36638A12CB990C FOREIGN KEY (bank_account_id) REFERENCES bank_account (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE bank_statement_import ADD CONSTRAINT FK_AD36638AB03A8386 FOREIGN KEY (created_by_id) REFERENCES user (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE bank_transaction ADD match_status ENUM(\'unmatched\', \'partial\', \'matched\', \'ignored\', \'outgoing\') DEFAULT \'unmatched\' NOT NULL');
		$this->addSql('ALTER TABLE bank_transaction ADD CONSTRAINT FK_50BCB3AE5A310080 FOREIGN KEY (import_batch_id) REFERENCES bank_statement_import (id) ON DELETE SET NULL');
		$this->addSql('CREATE INDEX IDX_50BCB3AE12CB990C488306DD ON bank_transaction (bank_account_id, booked_on)');
		$this->addSql('CREATE INDEX IDX_50BCB3AE12CB990CDA6F9C1D ON bank_transaction (bank_account_id, match_status)');
		$this->addSql('CREATE INDEX IDX_50BCB3AE5A310080 ON bank_transaction (import_batch_id)');
		$this->addSql("UPDATE bank_transaction SET match_status = 'outgoing' WHERE amount_amount < 0");
		foreach (['bank:read', 'bank:write'] as $scope) {
			$this->addSql('INSERT INTO oauth_scope (identifier) VALUES (?)', [$scope]);
		}
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE bank_transaction DROP FOREIGN KEY FK_50BCB3AE5A310080');
		$this->addSql('ALTER TABLE bank_statement_import DROP FOREIGN KEY FK_AD36638A979B1AD6');
		$this->addSql('ALTER TABLE bank_statement_import DROP FOREIGN KEY FK_AD36638A12CB990C');
		$this->addSql('ALTER TABLE bank_statement_import DROP FOREIGN KEY FK_AD36638AB03A8386');
		$this->addSql('DROP TABLE bank_statement_import');
		$this->addSql('DROP INDEX IDX_50BCB3AE12CB990C488306DD ON bank_transaction');
		$this->addSql('DROP INDEX IDX_50BCB3AE12CB990CDA6F9C1D ON bank_transaction');
		$this->addSql('DROP INDEX IDX_50BCB3AE5A310080 ON bank_transaction');
		$this->addSql('ALTER TABLE bank_transaction DROP match_status');
		$this->addSql("DELETE FROM oauth_scope WHERE identifier IN ('bank:read', 'bank:write')");
	}
}
