<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Kategorie na vydaných dokladech (hlavička document.category_id, položka document_item.category_id) a výchozí
 * kategorie firmy (příjem / výdaj). Kategorie položky je interní členění: trigger neměnnosti položek zamčeného
 * dokladu nově pustí změnu, která mění jen category_id (a updated_at). Stávajícím firmám se nastaví výchozí
 * „Prodej služeb“ a stávajícím vydaným dokladům kategorie hlavičky.
 */
final class Version20261108130616 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Kategorie na dokladech a položkách, výchozí kategorie firmy; trigger položek pouští změnu kategorie';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE company ADD default_income_category_id BIGINT UNSIGNED DEFAULT NULL, ADD default_expense_category_id BIGINT UNSIGNED DEFAULT NULL');
		$this->addSql('ALTER TABLE company ADD CONSTRAINT FK_4FBF094F33BD7EC3 FOREIGN KEY (default_income_category_id) REFERENCES finance_category (id) ON DELETE SET NULL');
		$this->addSql('ALTER TABLE company ADD CONSTRAINT FK_4FBF094FC2F6DA24 FOREIGN KEY (default_expense_category_id) REFERENCES finance_category (id) ON DELETE SET NULL');
		$this->addSql('CREATE INDEX IDX_4FBF094F33BD7EC3 ON company (default_income_category_id)');
		$this->addSql('CREATE INDEX IDX_4FBF094FC2F6DA24 ON company (default_expense_category_id)');
		$this->addSql('ALTER TABLE document ADD category_id BIGINT UNSIGNED DEFAULT NULL');
		$this->addSql('ALTER TABLE document ADD CONSTRAINT FK_D8698A7612469DE2 FOREIGN KEY (category_id) REFERENCES finance_category (id) ON DELETE SET NULL');
		$this->addSql('CREATE INDEX IDX_D8698A7612469DE2 ON document (category_id)');
		$this->addSql('ALTER TABLE document_item ADD category_id BIGINT UNSIGNED DEFAULT NULL');
		$this->addSql('ALTER TABLE document_item ADD CONSTRAINT FK_B8AFA98D12469DE2 FOREIGN KEY (category_id) REFERENCES finance_category (id) ON DELETE SET NULL');
		$this->addSql('CREATE INDEX IDX_B8AFA98D12469DE2 ON document_item (category_id)');

		$this->addSql("UPDATE company c JOIN finance_category f ON f.company_id = c.id AND f.code = 'services_sale' SET c.default_income_category_id = f.id");
		$this->addSql("UPDATE document d JOIN company c ON c.id = d.company_id SET d.category_id = c.default_income_category_id");

		// změna jen kategorie položky (interní členění) je povolená i na zamčeném dokladu
		$this->addSql('DROP TRIGGER IF EXISTS document_item_before_update');
		$this->addSql("CREATE TRIGGER document_item_before_update BEFORE UPDATE ON document_item FOR EACH ROW
			BEGIN
				IF NOT (NEW.position <=> OLD.position AND NEW.name <=> OLD.name AND NEW.quantity <=> OLD.quantity AND NEW.unit_code <=> OLD.unit_code AND NEW.vat_rate <=> OLD.vat_rate AND NEW.vat_amount_amount <=> OLD.vat_amount_amount AND NEW.vat_amount_currency <=> OLD.vat_amount_currency AND NEW.unit_price_amount <=> OLD.unit_price_amount AND NEW.unit_price_currency <=> OLD.unit_price_currency AND NEW.line_total_amount <=> OLD.line_total_amount AND NEW.line_total_currency <=> OLD.line_total_currency AND NEW.line_total_with_vat_amount <=> OLD.line_total_with_vat_amount AND NEW.line_total_with_vat_currency <=> OLD.line_total_with_vat_currency AND NEW.document_id <=> OLD.document_id)
					AND (SELECT locked_at IS NOT NULL OR status = 'cancelled' FROM document WHERE id = OLD.document_id) THEN
					SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'document_item: doklad je zamčený (odeslaný) nebo stornovaný, položky jsou neměnné';
				END IF;
			END");
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP TRIGGER IF EXISTS document_item_before_update');
		$this->addSql("CREATE TRIGGER document_item_before_update BEFORE UPDATE ON document_item FOR EACH ROW
			BEGIN
				IF (SELECT locked_at IS NOT NULL OR status = 'cancelled' FROM document WHERE id = OLD.document_id) THEN
					SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'document_item: doklad je zamčený (odeslaný) nebo stornovaný, položky jsou neměnné';
				END IF;
			END");
		$this->addSql('ALTER TABLE company DROP FOREIGN KEY FK_4FBF094F33BD7EC3');
		$this->addSql('ALTER TABLE company DROP FOREIGN KEY FK_4FBF094FC2F6DA24');
		$this->addSql('DROP INDEX IDX_4FBF094F33BD7EC3 ON company');
		$this->addSql('DROP INDEX IDX_4FBF094FC2F6DA24 ON company');
		$this->addSql('ALTER TABLE company DROP default_income_category_id, DROP default_expense_category_id');
		$this->addSql('ALTER TABLE document DROP FOREIGN KEY FK_D8698A7612469DE2');
		$this->addSql('DROP INDEX IDX_D8698A7612469DE2 ON document');
		$this->addSql('ALTER TABLE document DROP category_id');
		$this->addSql('ALTER TABLE document_item DROP FOREIGN KEY FK_B8AFA98D12469DE2');
		$this->addSql('DROP INDEX IDX_B8AFA98D12469DE2 ON document_item');
		$this->addSql('ALTER TABLE document_item DROP category_id');
	}
}
