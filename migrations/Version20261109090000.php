<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * E-mailová šablona opravného daňového dokladu `correction_issued`; firmy bez
 * uloženého záznamu používají výchozí text.
 */
final class Version20261109090000 extends AbstractMigration
{
	private const string Old = "'invoice_issued','invoice_paid','payment_reminder','invoice_cancelled','proforma_issued','proforma_reminder','proforma_cancelled','invoice_from_proforma'";


	public function getDescription(): string
	{
		return 'Šablona e-mailu correction_issued';
	}

	public function up(Schema $schema): void
	{
		$new = self::Old . ",'correction_issued'";
		$this->addSql("ALTER TABLE mail_template MODIFY type ENUM($new) NOT NULL");
		$this->addSql("ALTER TABLE document_delivery MODIFY template_type ENUM($new) DEFAULT NULL");
	}

	public function down(Schema $schema): void
	{
		$this->addSql("DELETE FROM mail_template WHERE type = 'correction_issued'");
		$this->addSql("UPDATE document_delivery SET template_type = NULL WHERE template_type = 'correction_issued'");
		$this->addSql('ALTER TABLE mail_template MODIFY type ENUM(' . self::Old . ') NOT NULL');
		$this->addSql('ALTER TABLE document_delivery MODIFY template_type ENUM(' . self::Old . ') DEFAULT NULL');
	}
}
