<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * E-maily výzev k úhradě: typy šablon výzvy (vystavení, připomínka, zrušení) a faktury z výzvy, nastavení firmy
 * „automaticky odeslat fakturu vystavenou po úhradě výzvy“ (výchozí vypnuto).
 */
final class Version20261108191417 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Výzvy k úhradě: šablony e-mailů, automatické odeslání faktury';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE company ADD proforma_auto_send_invoice TINYINT DEFAULT 0 NOT NULL');
		$this->addSql('ALTER TABLE document_delivery CHANGE template_type template_type ENUM(\'invoice_issued\', \'invoice_paid\', \'payment_reminder\', \'invoice_cancelled\', \'proforma_issued\', \'proforma_reminder\', \'proforma_cancelled\', \'invoice_from_proforma\') DEFAULT NULL');
		$this->addSql('ALTER TABLE mail_template CHANGE type type ENUM(\'invoice_issued\', \'invoice_paid\', \'payment_reminder\', \'invoice_cancelled\', \'proforma_issued\', \'proforma_reminder\', \'proforma_cancelled\', \'invoice_from_proforma\') NOT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql("DELETE FROM mail_template WHERE type IN ('proforma_issued', 'proforma_reminder', 'proforma_cancelled', 'invoice_from_proforma')");
		$this->addSql("UPDATE document_delivery SET template_type = NULL WHERE template_type IN ('proforma_issued', 'proforma_reminder', 'proforma_cancelled', 'invoice_from_proforma')");
		$this->addSql('ALTER TABLE company DROP proforma_auto_send_invoice');
		$this->addSql('ALTER TABLE document_delivery CHANGE template_type template_type ENUM(\'invoice_issued\', \'invoice_paid\', \'payment_reminder\', \'invoice_cancelled\') DEFAULT NULL');
		$this->addSql('ALTER TABLE mail_template CHANGE type type ENUM(\'invoice_issued\', \'invoice_paid\', \'payment_reminder\', \'invoice_cancelled\') NOT NULL');
	}
}
