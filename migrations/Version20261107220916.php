<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Výchozí schéma (tenant, firmy, kontakty, číselné řady, doklady, platby, soubory, audit, OAuth),
 * triggery neměnnosti položek vystaveného dokladu a číselník OAuth scopes.
 */
final class Version20261107220916 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Výchozí schéma';
	}


	/**
	 * Triggery na document_item při zapnutém binlogu vyžadují právo SUPER, nebo log_bin_trust_function_creators=1.
	 * Kontrola před prvním DDL – jinak by tabulky vznikly (DDL v MySQL commituje) a migrace zůstala napůl.
	 */
	public function preUp(Schema $schema): void
	{
		$row = $this->connection->fetchAssociative('SELECT @@log_bin AS log_bin, @@log_bin_trust_function_creators AS trust');
		if ($row === false || !(int) $row['log_bin'] || (int) $row['trust']) {
			return;
		}
		try {
			// uživatel s právem SUPER / SYSTEM_VARIABLES_ADMIN si ho zapne sám (triggery by mu prošly i tak)
			$this->connection->executeStatement('SET GLOBAL log_bin_trust_function_creators = 1');
		} catch (\Doctrine\DBAL\Exception) {
			$this->abortIf(true, 'MySQL má zapnutý binární log a uživatel aplikace nemá právo SUPER, takže nemůže založit '
				. 'triggery neměnnosti dokladů. Spusťte MySQL s volbou --log-bin-trust-function-creators=1 '
				. '(viz command v docker/docker-compose.production.example.yml), případně jako root '
				. '„SET PERSIST log_bin_trust_function_creators = 1“, nebo binlog vypněte (--disable-log-bin).');
		}
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE account (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, name VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE account_user (role VARCHAR(20) DEFAULT NULL, account_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL, INDEX IDX_10051E39B6B5FBA (account_id), INDEX IDX_10051E3A76ED395 (user_id), PRIMARY KEY (account_id, user_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE audit_log (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, account_id BIGINT UNSIGNED NOT NULL, company_id BIGINT UNSIGNED DEFAULT NULL, user_id BIGINT UNSIGNED DEFAULT NULL, oauth_client_id VARCHAR(100) DEFAULT NULL, channel ENUM(\'web\', \'api\', \'mcp\', \'cli\') NOT NULL, action VARCHAR(60) NOT NULL, entity_type VARCHAR(60) NOT NULL, entity_id BIGINT UNSIGNED DEFAULT NULL, payload JSON NOT NULL, created_at DATETIME NOT NULL, INDEX IDX_F6E1C0F59B6B5FBA8B8E8428 (account_id, created_at), INDEX IDX_F6E1C0F5C412EE0281257D5D (entity_type, entity_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE bank_account (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, name VARCHAR(255) NOT NULL, currency CHAR(3) NOT NULL, account_number VARCHAR(20) NOT NULL, bank_code CHAR(4) NOT NULL, iban VARCHAR(34) DEFAULT NULL, bic VARCHAR(11) DEFAULT NULL, is_default TINYINT NOT NULL, pairing_enabled TINYINT DEFAULT 0 NOT NULL, active TINYINT NOT NULL, sort_order INT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, company_id BIGINT UNSIGNED NOT NULL, INDEX IDX_53A23E0A979B1AD64B1EFC02 (company_id, active), INDEX IDX_53A23E0A979B1AD6 (company_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE bank_transaction (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, booked_on DATE NOT NULL, counterparty_account VARCHAR(40) DEFAULT NULL, counterparty_bank_code VARCHAR(4) DEFAULT NULL, counterparty_name VARCHAR(255) DEFAULT NULL, variable_symbol VARCHAR(10) DEFAULT NULL, constant_symbol VARCHAR(10) DEFAULT NULL, specific_symbol VARCHAR(10) DEFAULT NULL, message LONGTEXT DEFAULT NULL, external_id VARCHAR(100) NOT NULL, source ENUM(\'import\', \'manual\') NOT NULL, raw_data JSON NOT NULL, import_batch_id BIGINT UNSIGNED DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, amount_amount NUMERIC(15, 2) NOT NULL, amount_currency CHAR(3) NOT NULL, bank_account_id BIGINT UNSIGNED NOT NULL, INDEX IDX_50BCB3AE6377B36E (variable_symbol), UNIQUE INDEX UNIQ_50BCB3AE12CB990C9F75D7B0 (bank_account_id, external_id), INDEX IDX_50BCB3AE12CB990C (bank_account_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE company (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, name VARCHAR(255) NOT NULL, legal_form ENUM(\'individual\', \'legal_entity\') NOT NULL, ico CHAR(8) DEFAULT NULL, dic VARCHAR(12) DEFAULT NULL, registry_text LONGTEXT NOT NULL, email VARCHAR(255) DEFAULT NULL, phone VARCHAR(50) DEFAULT NULL, web VARCHAR(255) DEFAULT NULL, vat_payer TINYINT DEFAULT 0 NOT NULL, vat_identified_person TINYINT DEFAULT 0 NOT NULL, vat_payer_since DATE DEFAULT NULL, default_due_days INT DEFAULT 14 NOT NULL, default_currency CHAR(3) DEFAULT \'CZK\' NOT NULL, default_note_before LONGTEXT NOT NULL, default_note_footer LONGTEXT NOT NULL, logo_file_id BIGINT UNSIGNED DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, street VARCHAR(255) NOT NULL, city VARCHAR(255) NOT NULL, zip VARCHAR(20) NOT NULL, country CHAR(2) NOT NULL, account_id BIGINT UNSIGNED NOT NULL, INDEX IDX_4FBF094F9B6B5FBA (account_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE contact (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, name VARCHAR(255) NOT NULL, ico VARCHAR(8) DEFAULT NULL, dic VARCHAR(14) DEFAULT NULL, email VARCHAR(255) DEFAULT NULL, phone VARCHAR(50) DEFAULT NULL, default_due_days INT DEFAULT NULL, note LONGTEXT NOT NULL, active TINYINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, street VARCHAR(255) NOT NULL, city VARCHAR(255) NOT NULL, zip VARCHAR(20) NOT NULL, country CHAR(2) NOT NULL, account_id BIGINT UNSIGNED NOT NULL, INDEX IDX_4C62E6389B6B5FBA5E237E06 (account_id, name), INDEX IDX_4C62E6389B6B5FBA2B9A6D10 (account_id, ico), INDEX IDX_4C62E6389B6B5FBA (account_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE document (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, type ENUM(\'invoice\', \'proforma\', \'tax_document\', \'correction\', \'quote\', \'order\', \'receipt\') NOT NULL, status ENUM(\'draft\', \'issued\', \'cancelled\') NOT NULL, payment_status ENUM(\'unpaid\', \'partially_paid\', \'paid\', \'overpaid\') NOT NULL, number VARCHAR(20) DEFAULT NULL, variable_symbol VARCHAR(10) DEFAULT NULL, constant_symbol VARCHAR(10) DEFAULT NULL, specific_symbol VARCHAR(10) DEFAULT NULL, issue_date DATE NOT NULL, taxable_supply_date DATE DEFAULT NULL, due_date DATE NOT NULL, currency CHAR(3) NOT NULL, exchange_rate NUMERIC(12, 6) DEFAULT \'1.000000\' NOT NULL, language CHAR(2) DEFAULT \'cs\' NOT NULL, rounding ENUM(\'none\', \'whole_currency\') DEFAULT \'none\' NOT NULL, vat_mode ENUM(\'none\', \'with_vat\') DEFAULT \'none\' NOT NULL, reverse_charge TINYINT DEFAULT 0 NOT NULL, exemption_reason VARCHAR(255) DEFAULT NULL, supplier_registry_text LONGTEXT NOT NULL, supplier_vat_payer TINYINT DEFAULT 0 NOT NULL, supplier_phone VARCHAR(50) DEFAULT NULL, note_before LONGTEXT NOT NULL, note_footer LONGTEXT NOT NULL, internal_note LONGTEXT NOT NULL, tags JSON NOT NULL, content_hash CHAR(64) DEFAULT NULL, pdf_template_version VARCHAR(10) DEFAULT NULL, issued_at DATETIME DEFAULT NULL, cancelled_at DATETIME DEFAULT NULL, cancelled_reason VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, subtotal_amount NUMERIC(15, 2) NOT NULL, subtotal_currency CHAR(3) NOT NULL, vat_total_amount NUMERIC(15, 2) NOT NULL, vat_total_currency CHAR(3) NOT NULL, rounding_adjustment_amount NUMERIC(15, 2) NOT NULL, rounding_adjustment_currency CHAR(3) NOT NULL, total_amount NUMERIC(15, 2) NOT NULL, total_currency CHAR(3) NOT NULL, native_total_amount NUMERIC(15, 2) NOT NULL, native_total_currency CHAR(3) NOT NULL, paid_amount_amount NUMERIC(15, 2) NOT NULL, paid_amount_currency CHAR(3) NOT NULL, supplier_name VARCHAR(255) NOT NULL, supplier_ico VARCHAR(8) DEFAULT NULL, supplier_dic VARCHAR(14) DEFAULT NULL, supplier_street VARCHAR(255) NOT NULL, supplier_city VARCHAR(255) NOT NULL, supplier_zip VARCHAR(20) NOT NULL, supplier_country CHAR(2) NOT NULL, supplier_email VARCHAR(255) DEFAULT NULL, supplier_bank_account_number VARCHAR(20) DEFAULT NULL, supplier_bank_code CHAR(4) DEFAULT NULL, supplier_iban VARCHAR(34) DEFAULT NULL, supplier_bic VARCHAR(11) DEFAULT NULL, customer_name VARCHAR(255) NOT NULL, customer_ico VARCHAR(8) DEFAULT NULL, customer_dic VARCHAR(14) DEFAULT NULL, customer_street VARCHAR(255) NOT NULL, customer_city VARCHAR(255) NOT NULL, customer_zip VARCHAR(20) NOT NULL, customer_country CHAR(2) NOT NULL, customer_email VARCHAR(255) DEFAULT NULL, company_id BIGINT UNSIGNED NOT NULL, number_series_id BIGINT UNSIGNED DEFAULT NULL, contact_id BIGINT UNSIGNED DEFAULT NULL, payment_method_id BIGINT UNSIGNED DEFAULT NULL, bank_account_id BIGINT UNSIGNED DEFAULT NULL, related_document_id BIGINT UNSIGNED DEFAULT NULL, pdf_file_id BIGINT UNSIGNED DEFAULT NULL, issued_by_id BIGINT UNSIGNED DEFAULT NULL, created_by_id BIGINT UNSIGNED DEFAULT NULL, INDEX IDX_D8698A76979B1AD67B00651CF279FFB6 (company_id, status, issue_date), INDEX IDX_D8698A76979B1AD66377B36E (company_id, variable_symbol), INDEX IDX_D8698A76979B1AD65E38FE8A (company_id, payment_status), UNIQUE INDEX UNIQ_D8698A76979B1AD696901F54 (company_id, number), INDEX IDX_D8698A76979B1AD6 (company_id), INDEX IDX_D8698A767FFACCE4 (number_series_id), INDEX IDX_D8698A76E7A1254A (contact_id), INDEX IDX_D8698A765AA1164F (payment_method_id), INDEX IDX_D8698A7612CB990C (bank_account_id), INDEX IDX_D8698A768D406B3 (related_document_id), INDEX IDX_D8698A76E071F843 (pdf_file_id), INDEX IDX_D8698A76784BB717 (issued_by_id), INDEX IDX_D8698A76B03A8386 (created_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE document_item (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, position INT NOT NULL, name VARCHAR(255) NOT NULL, quantity NUMERIC(12, 3) NOT NULL, unit_code VARCHAR(10) NOT NULL, vat_rate NUMERIC(5, 2) DEFAULT NULL, vat_amount_amount NUMERIC(15, 2) DEFAULT NULL, vat_amount_currency CHAR(3) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, unit_price_amount NUMERIC(15, 2) NOT NULL, unit_price_currency CHAR(3) NOT NULL, line_total_amount NUMERIC(15, 2) NOT NULL, line_total_currency CHAR(3) NOT NULL, line_total_with_vat_amount NUMERIC(15, 2) NOT NULL, line_total_with_vat_currency CHAR(3) NOT NULL, document_id BIGINT UNSIGNED NOT NULL, INDEX IDX_B8AFA98DC33F7837462CE4F5 (document_id, position), INDEX IDX_B8AFA98DC33F7837 (document_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE document_vat_summary (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, vat_rate NUMERIC(5, 2) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, base_amount NUMERIC(15, 2) NOT NULL, base_currency CHAR(3) NOT NULL, vat_amount NUMERIC(15, 2) NOT NULL, vat_currency CHAR(3) NOT NULL, document_id BIGINT UNSIGNED NOT NULL, INDEX IDX_B391BBD6C33F7837 (document_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE idempotency_key (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, account_id BIGINT UNSIGNED NOT NULL, idempotency_key VARCHAR(255) NOT NULL, request_hash CHAR(64) NOT NULL, response JSON NOT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_7FD1C1479B6B5FBA7FD1C147 (account_id, idempotency_key), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE login_attempt (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, email VARCHAR(255) NOT NULL, ip VARCHAR(45) NOT NULL, attempted_at DATETIME NOT NULL, INDEX IDX_8C11C1BE7927C74F14212C1 (email, attempted_at), INDEX IDX_8C11C1BA5E3B32DF14212C1 (ip, attempted_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE number_series (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, document_type ENUM(\'invoice\', \'proforma\', \'tax_document\', \'correction\', \'quote\', \'order\', \'receipt\') NOT NULL, code VARCHAR(10) NOT NULL, name VARCHAR(100) NOT NULL, format VARCHAR(50) NOT NULL, reset_period ENUM(\'year\', \'month\', \'never\') NOT NULL, is_default TINYINT NOT NULL, active TINYINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, company_id BIGINT UNSIGNED NOT NULL, UNIQUE INDEX UNIQ_AF14022C979B1AD62B6ADBBA77153098 (company_id, document_type, code), INDEX IDX_AF14022C979B1AD6 (company_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE number_series_counter (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, period_key VARCHAR(7) NOT NULL, last_number INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, number_series_id BIGINT UNSIGNED NOT NULL, UNIQUE INDEX UNIQ_E61C5BFF7FFACCE480C3B793 (number_series_id, period_key), INDEX IDX_E61C5BFF7FFACCE4 (number_series_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE oauth_access_token (identifier VARCHAR(100) NOT NULL, expires_at DATETIME NOT NULL, revoked TINYINT NOT NULL, created_at DATETIME NOT NULL, client_identifier VARCHAR(255) NOT NULL, user_id BIGINT UNSIGNED DEFAULT NULL, account_id BIGINT UNSIGNED NOT NULL, scopes JSON NOT NULL, INDEX IDX_F7FA86A4E77ABE2BA76ED395 (client_identifier, user_id), PRIMARY KEY (identifier)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE oauth_auth_code (identifier VARCHAR(100) NOT NULL, expires_at DATETIME NOT NULL, revoked TINYINT NOT NULL, created_at DATETIME NOT NULL, client_identifier VARCHAR(255) NOT NULL, user_identifier VARCHAR(50) NOT NULL, PRIMARY KEY (identifier)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE oauth_client (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, identifier VARCHAR(255) NOT NULL, account_id BIGINT UNSIGNED DEFAULT NULL, name VARCHAR(255) NOT NULL, kind ENUM(\'registered\', \'cimd\') NOT NULL, is_confidential TINYINT NOT NULL, secret_hash VARCHAR(255) DEFAULT NULL, redirect_uris JSON NOT NULL, scopes JSON NOT NULL, metadata_url VARCHAR(1024) DEFAULT NULL, metadata JSON DEFAULT NULL, metadata_fetched_at DATETIME DEFAULT NULL, active TINYINT DEFAULT 1 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_AD73274D772E836A (identifier), INDEX IDX_AD73274D9B6B5FBA (account_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE oauth_client_source (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, account_id BIGINT UNSIGNED NOT NULL, host_pattern VARCHAR(255) NOT NULL, enabled TINYINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_98BFE2009B6B5FBA9440D0BF (account_id, host_pattern), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE oauth_consent (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, last_used_at DATETIME DEFAULT NULL, revoked_at DATETIME DEFAULT NULL, user_id BIGINT UNSIGNED NOT NULL, account_id BIGINT UNSIGNED NOT NULL, client_identifier VARCHAR(255) NOT NULL, scopes JSON NOT NULL, granted_at DATETIME NOT NULL, INDEX IDX_7014A765A76ED3959B6B5FBAE77ABE2B (user_id, account_id, client_identifier), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE oauth_refresh_token (identifier VARCHAR(100) NOT NULL, expires_at DATETIME NOT NULL, revoked TINYINT NOT NULL, created_at DATETIME NOT NULL, access_token_identifier VARCHAR(100) NOT NULL, INDEX IDX_55DCF7558E5675DC (access_token_identifier), PRIMARY KEY (identifier)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE oauth_scope (identifier VARCHAR(50) NOT NULL, PRIMARY KEY (identifier)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE payment (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, paid_on DATE NOT NULL, exchange_rate NUMERIC(12, 6) NOT NULL, note LONGTEXT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, amount_amount NUMERIC(15, 2) NOT NULL, amount_currency CHAR(3) NOT NULL, native_amount_amount NUMERIC(15, 2) NOT NULL, native_amount_currency CHAR(3) NOT NULL, company_id BIGINT UNSIGNED NOT NULL, document_id BIGINT UNSIGNED NOT NULL, bank_transaction_id BIGINT UNSIGNED DEFAULT NULL, bank_account_id BIGINT UNSIGNED DEFAULT NULL, payment_method_id BIGINT UNSIGNED DEFAULT NULL, created_by_id BIGINT UNSIGNED DEFAULT NULL, INDEX IDX_6D28840D979B1AD6BD45F478 (company_id, paid_on), INDEX IDX_6D28840D979B1AD6 (company_id), INDEX IDX_6D28840DC33F7837 (document_id), INDEX IDX_6D28840DB898B7D6 (bank_transaction_id), INDEX IDX_6D28840D12CB990C (bank_account_id), INDEX IDX_6D28840D5AA1164F (payment_method_id), INDEX IDX_6D28840DB03A8386 (created_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE payment_method (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, code ENUM(\'transfer\', \'cash\', \'card\', \'other\') NOT NULL, label VARCHAR(100) NOT NULL, rounding ENUM(\'none\', \'whole_currency\') DEFAULT \'none\' NOT NULL, show_bank_details TINYINT NOT NULL, show_qr TINYINT NOT NULL, is_default TINYINT NOT NULL, active TINYINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, company_id BIGINT UNSIGNED NOT NULL, INDEX IDX_7B61A1F6979B1AD6 (company_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE stored_file (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, account_id BIGINT UNSIGNED NOT NULL, company_id BIGINT UNSIGNED DEFAULT NULL, kind ENUM(\'invoice_pdf\', \'logo\', \'attachment\') NOT NULL, path VARCHAR(255) NOT NULL, filename VARCHAR(255) NOT NULL, mime VARCHAR(100) NOT NULL, size INT UNSIGNED NOT NULL, sha256 CHAR(64) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX IDX_C339E77C9B6B5FBA979B1AD6 (account_id, company_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE unit (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, code VARCHAR(10) NOT NULL, label VARCHAR(50) NOT NULL, sort_order INT NOT NULL, active TINYINT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, company_id BIGINT UNSIGNED NOT NULL, UNIQUE INDEX UNIQ_DCBB0C53979B1AD677153098 (company_id, code), INDEX IDX_DCBB0C53979B1AD6 (company_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE user (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, email VARCHAR(255) NOT NULL, password_hash VARCHAR(255) NOT NULL, name VARCHAR(255) NOT NULL, last_login_at DATETIME DEFAULT NULL, session_version INT UNSIGNED DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX UNIQ_8D93D649E7927C74 (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('ALTER TABLE account_user ADD CONSTRAINT FK_10051E39B6B5FBA FOREIGN KEY (account_id) REFERENCES account (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE account_user ADD CONSTRAINT FK_10051E3A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE bank_account ADD CONSTRAINT FK_53A23E0A979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE bank_transaction ADD CONSTRAINT FK_50BCB3AE12CB990C FOREIGN KEY (bank_account_id) REFERENCES bank_account (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE company ADD CONSTRAINT FK_4FBF094F9B6B5FBA FOREIGN KEY (account_id) REFERENCES account (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE contact ADD CONSTRAINT FK_4C62E6389B6B5FBA FOREIGN KEY (account_id) REFERENCES account (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE document ADD CONSTRAINT FK_D8698A76979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE document ADD CONSTRAINT FK_D8698A767FFACCE4 FOREIGN KEY (number_series_id) REFERENCES number_series (id) ON DELETE RESTRICT');
		$this->addSql('ALTER TABLE document ADD CONSTRAINT FK_D8698A76E7A1254A FOREIGN KEY (contact_id) REFERENCES contact (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE document ADD CONSTRAINT FK_D8698A765AA1164F FOREIGN KEY (payment_method_id) REFERENCES payment_method (id) ON DELETE RESTRICT');
		$this->addSql('ALTER TABLE document ADD CONSTRAINT FK_D8698A7612CB990C FOREIGN KEY (bank_account_id) REFERENCES bank_account (id) ON DELETE RESTRICT');
		$this->addSql('ALTER TABLE document ADD CONSTRAINT FK_D8698A768D406B3 FOREIGN KEY (related_document_id) REFERENCES document (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE document ADD CONSTRAINT FK_D8698A76E071F843 FOREIGN KEY (pdf_file_id) REFERENCES stored_file (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE document ADD CONSTRAINT FK_D8698A76784BB717 FOREIGN KEY (issued_by_id) REFERENCES user (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE document ADD CONSTRAINT FK_D8698A76B03A8386 FOREIGN KEY (created_by_id) REFERENCES user (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE document_item ADD CONSTRAINT FK_B8AFA98DC33F7837 FOREIGN KEY (document_id) REFERENCES document (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE document_vat_summary ADD CONSTRAINT FK_B391BBD6C33F7837 FOREIGN KEY (document_id) REFERENCES document (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE number_series ADD CONSTRAINT FK_AF14022C979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE number_series_counter ADD CONSTRAINT FK_E61C5BFF7FFACCE4 FOREIGN KEY (number_series_id) REFERENCES number_series (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE payment ADD CONSTRAINT FK_6D28840D979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE payment ADD CONSTRAINT FK_6D28840DC33F7837 FOREIGN KEY (document_id) REFERENCES document (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE payment ADD CONSTRAINT FK_6D28840DB898B7D6 FOREIGN KEY (bank_transaction_id) REFERENCES bank_transaction (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE payment ADD CONSTRAINT FK_6D28840D12CB990C FOREIGN KEY (bank_account_id) REFERENCES bank_account (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE payment ADD CONSTRAINT FK_6D28840D5AA1164F FOREIGN KEY (payment_method_id) REFERENCES payment_method (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE payment ADD CONSTRAINT FK_6D28840DB03A8386 FOREIGN KEY (created_by_id) REFERENCES user (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE payment_method ADD CONSTRAINT FK_7B61A1F6979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE unit ADD CONSTRAINT FK_DCBB0C53979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE CASCADE');

		// třetí pojistka neměnnosti: položky dokladu, který není koncept, nejde změnit ani smazat
		// (FK ON DELETE CASCADE triggery nespouští – smazání konceptu i firmy funguje)
		$this->addSql("CREATE TRIGGER document_item_before_update BEFORE UPDATE ON document_item FOR EACH ROW
            BEGIN
                IF (SELECT status FROM document WHERE id = OLD.document_id) <> 'draft' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'document_item: doklad není koncept, položky jsou neměnné';
                END IF;
            END");
		$this->addSql("CREATE TRIGGER document_item_before_delete BEFORE DELETE ON document_item FOR EACH ROW
            BEGIN
                IF (SELECT status FROM document WHERE id = OLD.document_id) <> 'draft' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'document_item: doklad není koncept, položky jsou neměnné';
                END IF;
            END");
		$this->addSql("CREATE TRIGGER document_item_before_insert BEFORE INSERT ON document_item FOR EACH ROW
            BEGIN
                IF (SELECT status FROM document WHERE id = NEW.document_id) <> 'draft' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'document_item: doklad není koncept, položky nejde přidat';
                END IF;
            END");

		foreach (['contacts:read', 'contacts:write', 'invoices:read', 'invoices:write', 'payments:write', 'settings:read', 'settings:write'] as $scope) {
			$this->addSql('INSERT INTO oauth_scope (identifier) VALUES (?)', [$scope]);
		}
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP TRIGGER IF EXISTS document_item_before_update');
		$this->addSql('DROP TRIGGER IF EXISTS document_item_before_delete');
		$this->addSql('DROP TRIGGER IF EXISTS document_item_before_insert');
		$this->addSql('ALTER TABLE account_user DROP FOREIGN KEY FK_10051E39B6B5FBA');
		$this->addSql('ALTER TABLE account_user DROP FOREIGN KEY FK_10051E3A76ED395');
		$this->addSql('ALTER TABLE bank_account DROP FOREIGN KEY FK_53A23E0A979B1AD6');
		$this->addSql('ALTER TABLE bank_transaction DROP FOREIGN KEY FK_50BCB3AE12CB990C');
		$this->addSql('ALTER TABLE company DROP FOREIGN KEY FK_4FBF094F9B6B5FBA');
		$this->addSql('ALTER TABLE contact DROP FOREIGN KEY FK_4C62E6389B6B5FBA');
		$this->addSql('ALTER TABLE document DROP FOREIGN KEY FK_D8698A76979B1AD6');
		$this->addSql('ALTER TABLE document DROP FOREIGN KEY FK_D8698A767FFACCE4');
		$this->addSql('ALTER TABLE document DROP FOREIGN KEY FK_D8698A76E7A1254A');
		$this->addSql('ALTER TABLE document DROP FOREIGN KEY FK_D8698A765AA1164F');
		$this->addSql('ALTER TABLE document DROP FOREIGN KEY FK_D8698A7612CB990C');
		$this->addSql('ALTER TABLE document DROP FOREIGN KEY FK_D8698A768D406B3');
		$this->addSql('ALTER TABLE document DROP FOREIGN KEY FK_D8698A76E071F843');
		$this->addSql('ALTER TABLE document DROP FOREIGN KEY FK_D8698A76784BB717');
		$this->addSql('ALTER TABLE document DROP FOREIGN KEY FK_D8698A76B03A8386');
		$this->addSql('ALTER TABLE document_item DROP FOREIGN KEY FK_B8AFA98DC33F7837');
		$this->addSql('ALTER TABLE document_vat_summary DROP FOREIGN KEY FK_B391BBD6C33F7837');
		$this->addSql('ALTER TABLE number_series DROP FOREIGN KEY FK_AF14022C979B1AD6');
		$this->addSql('ALTER TABLE number_series_counter DROP FOREIGN KEY FK_E61C5BFF7FFACCE4');
		$this->addSql('ALTER TABLE payment DROP FOREIGN KEY FK_6D28840D979B1AD6');
		$this->addSql('ALTER TABLE payment DROP FOREIGN KEY FK_6D28840DC33F7837');
		$this->addSql('ALTER TABLE payment DROP FOREIGN KEY FK_6D28840DB898B7D6');
		$this->addSql('ALTER TABLE payment DROP FOREIGN KEY FK_6D28840D12CB990C');
		$this->addSql('ALTER TABLE payment DROP FOREIGN KEY FK_6D28840D5AA1164F');
		$this->addSql('ALTER TABLE payment DROP FOREIGN KEY FK_6D28840DB03A8386');
		$this->addSql('ALTER TABLE payment_method DROP FOREIGN KEY FK_7B61A1F6979B1AD6');
		$this->addSql('ALTER TABLE unit DROP FOREIGN KEY FK_DCBB0C53979B1AD6');
		$this->addSql('DROP TABLE account');
		$this->addSql('DROP TABLE account_user');
		$this->addSql('DROP TABLE audit_log');
		$this->addSql('DROP TABLE bank_account');
		$this->addSql('DROP TABLE bank_transaction');
		$this->addSql('DROP TABLE company');
		$this->addSql('DROP TABLE contact');
		$this->addSql('DROP TABLE document');
		$this->addSql('DROP TABLE document_item');
		$this->addSql('DROP TABLE document_vat_summary');
		$this->addSql('DROP TABLE idempotency_key');
		$this->addSql('DROP TABLE login_attempt');
		$this->addSql('DROP TABLE number_series');
		$this->addSql('DROP TABLE number_series_counter');
		$this->addSql('DROP TABLE oauth_access_token');
		$this->addSql('DROP TABLE oauth_auth_code');
		$this->addSql('DROP TABLE oauth_client');
		$this->addSql('DROP TABLE oauth_client_source');
		$this->addSql('DROP TABLE oauth_consent');
		$this->addSql('DROP TABLE oauth_refresh_token');
		$this->addSql('DROP TABLE oauth_scope');
		$this->addSql('DROP TABLE payment');
		$this->addSql('DROP TABLE payment_method');
		$this->addSql('DROP TABLE stored_file');
		$this->addSql('DROP TABLE unit');
		$this->addSql('DROP TABLE user');
	}
}
