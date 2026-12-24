<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Odesílání dokladů e-mailem: nastavení SMTP firmy (mail_settings), šablony (mail_template), historie odeslání
 * (document_delivery), fakturační e-maily kontaktu, zámek dokladu (document.sent_at, locked_at). Neměnnost se váže
 * na zámek: triggery na document_item nově testují locked_at / storno místo status <> 'draft'. Stávající vystavené
 * a stornované doklady se zamknou (odběratel je už dostal) se záznamem odeslání typu import.
 */
final class Version20261108091426 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'E-maily: SMTP firmy, šablony, historie odeslání; zámek dokladu odesláním místo neměnnosti vystavením';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE document_delivery (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, method ENUM(\'email\', \'manual\', \'import\') NOT NULL, status ENUM(\'sent\', \'failed\') NOT NULL, template_type ENUM(\'invoice_issued\', \'invoice_paid\', \'payment_reminder\', \'invoice_cancelled\') DEFAULT NULL, recipients JSON NOT NULL, cc JSON NOT NULL, bcc JSON NOT NULL, subject VARCHAR(255) DEFAULT NULL, body_html LONGTEXT DEFAULT NULL, body_text LONGTEXT DEFAULT NULL, message_id VARCHAR(255) DEFAULT NULL, error LONGTEXT DEFAULT NULL, note VARCHAR(255) DEFAULT NULL, sent_at DATETIME NOT NULL, channel ENUM(\'web\', \'api\', \'mcp\', \'cli\') NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, document_id BIGINT UNSIGNED NOT NULL, attachment_id BIGINT UNSIGNED DEFAULT NULL, created_by_id BIGINT UNSIGNED DEFAULT NULL, INDEX IDX_B8401D49C33F783796E4F388 (document_id, sent_at), INDEX IDX_B8401D49C33F7837 (document_id), INDEX IDX_B8401D49464E68B (attachment_id), INDEX IDX_B8401D49B03A8386 (created_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE mail_settings (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, enabled TINYINT DEFAULT 0 NOT NULL, smtp_host VARCHAR(255) NOT NULL, smtp_port SMALLINT UNSIGNED DEFAULT 587 NOT NULL, smtp_encryption ENUM(\'none\', \'ssl\', \'tls\') DEFAULT \'tls\' NOT NULL, smtp_username VARCHAR(255) DEFAULT NULL, smtp_password_encrypted LONGTEXT DEFAULT NULL, from_email VARCHAR(255) NOT NULL, from_name VARCHAR(255) NOT NULL, reply_to VARCHAR(255) DEFAULT NULL, bcc_self TINYINT DEFAULT 0 NOT NULL, last_test_at DATETIME DEFAULT NULL, last_test_ok TINYINT DEFAULT NULL, last_test_error LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, company_id BIGINT UNSIGNED NOT NULL, UNIQUE INDEX UNIQ_3892618D979B1AD6 (company_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE mail_template (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, type ENUM(\'invoice_issued\', \'invoice_paid\', \'payment_reminder\', \'invoice_cancelled\') NOT NULL, subject VARCHAR(255) NOT NULL, body_html LONGTEXT NOT NULL, body_text LONGTEXT DEFAULT NULL, attach_pdf TINYINT DEFAULT 1 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, company_id BIGINT UNSIGNED NOT NULL, updated_by_id BIGINT UNSIGNED DEFAULT NULL, UNIQUE INDEX UNIQ_4AB7DECB979B1AD68CDE5729 (company_id, type), INDEX IDX_4AB7DECB979B1AD6 (company_id), INDEX IDX_4AB7DECB896DBBDE (updated_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('ALTER TABLE document_delivery ADD CONSTRAINT FK_B8401D49C33F7837 FOREIGN KEY (document_id) REFERENCES document (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE document_delivery ADD CONSTRAINT FK_B8401D49464E68B FOREIGN KEY (attachment_id) REFERENCES stored_file (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE document_delivery ADD CONSTRAINT FK_B8401D49B03A8386 FOREIGN KEY (created_by_id) REFERENCES user (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE mail_settings ADD CONSTRAINT FK_3892618D979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE mail_template ADD CONSTRAINT FK_4AB7DECB979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE mail_template ADD CONSTRAINT FK_4AB7DECB896DBBDE FOREIGN KEY (updated_by_id) REFERENCES user (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE contact ADD billing_emails JSON DEFAULT NULL');
		$this->addSql('UPDATE contact SET billing_emails = JSON_ARRAY()');
		$this->addSql('ALTER TABLE contact MODIFY billing_emails JSON NOT NULL');
		$this->addSql('ALTER TABLE document ADD sent_at DATETIME DEFAULT NULL, ADD locked_at DATETIME DEFAULT NULL');
		$this->addSql('CREATE INDEX IDX_D8698A76979B1AD696E4F388 ON document (company_id, sent_at)');

		// stávající vystavené a stornované doklady: odeslané a zamčené (dosud byly neměnné od vystavení)
		$this->addSql("UPDATE document SET sent_at = COALESCE(issued_at, created_at), locked_at = COALESCE(issued_at, created_at) WHERE status IN ('issued', 'cancelled')");
		$this->addSql("INSERT INTO document_delivery (document_id, method, status, recipients, cc, bcc, note, sent_at, channel, created_at, updated_at)
			SELECT id, 'import', 'sent', JSON_ARRAY(), JSON_ARRAY(), JSON_ARRAY(), 'zamčeno při zavedení odesílání e-mailem', sent_at, 'cli', NOW(), NOW()
			FROM document WHERE status IN ('issued', 'cancelled')");

		foreach (['mail:read', 'mail:write', 'mail:send'] as $scope) {
			$this->addSql('INSERT INTO oauth_scope (identifier) VALUES (?)', [$scope]);
		}

		// triggery neměnnosti položek: zámek (locked_at) nebo storno místo „není koncept“
		$this->addSql('DROP TRIGGER IF EXISTS document_item_before_update');
		$this->addSql('DROP TRIGGER IF EXISTS document_item_before_delete');
		$this->addSql('DROP TRIGGER IF EXISTS document_item_before_insert');
		$this->addSql("CREATE TRIGGER document_item_before_update BEFORE UPDATE ON document_item FOR EACH ROW
			BEGIN
				IF (SELECT locked_at IS NOT NULL OR status = 'cancelled' FROM document WHERE id = OLD.document_id) THEN
					SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'document_item: doklad je zamčený (odeslaný) nebo stornovaný, položky jsou neměnné';
				END IF;
			END");
		$this->addSql("CREATE TRIGGER document_item_before_delete BEFORE DELETE ON document_item FOR EACH ROW
			BEGIN
				IF (SELECT locked_at IS NOT NULL OR status = 'cancelled' FROM document WHERE id = OLD.document_id) THEN
					SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'document_item: doklad je zamčený (odeslaný) nebo stornovaný, položky jsou neměnné';
				END IF;
			END");
		$this->addSql("CREATE TRIGGER document_item_before_insert BEFORE INSERT ON document_item FOR EACH ROW
			BEGIN
				IF (SELECT locked_at IS NOT NULL OR status = 'cancelled' FROM document WHERE id = NEW.document_id) THEN
					SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'document_item: doklad je zamčený (odeslaný) nebo stornovaný, položky nejde přidat';
				END IF;
			END");
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE document_delivery DROP FOREIGN KEY FK_B8401D49C33F7837');
		$this->addSql('ALTER TABLE document_delivery DROP FOREIGN KEY FK_B8401D49464E68B');
		$this->addSql('ALTER TABLE document_delivery DROP FOREIGN KEY FK_B8401D49B03A8386');
		$this->addSql('ALTER TABLE mail_settings DROP FOREIGN KEY FK_3892618D979B1AD6');
		$this->addSql('ALTER TABLE mail_template DROP FOREIGN KEY FK_4AB7DECB979B1AD6');
		$this->addSql('ALTER TABLE mail_template DROP FOREIGN KEY FK_4AB7DECB896DBBDE');
		$this->addSql('DROP TABLE document_delivery');
		$this->addSql('DROP TABLE mail_settings');
		$this->addSql('DROP TABLE mail_template');
		$this->addSql("DELETE FROM oauth_scope WHERE identifier IN ('mail:read', 'mail:write', 'mail:send')");
		$this->addSql('ALTER TABLE contact DROP billing_emails');
		$this->addSql('DROP INDEX IDX_D8698A76979B1AD696E4F388 ON document');
		$this->addSql('ALTER TABLE document DROP sent_at, DROP locked_at');
		$this->addSql('DROP TRIGGER IF EXISTS document_item_before_update');
		$this->addSql('DROP TRIGGER IF EXISTS document_item_before_delete');
		$this->addSql('DROP TRIGGER IF EXISTS document_item_before_insert');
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
	}
}
