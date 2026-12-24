<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * DPH na vydaných dokladech: režimy DPH, snapshot stavu dodavatele k DUZP,
 * daň v Kč u cizí měny (doklad i souhrn po sazbách).
 */
final class Version20261108224258 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'DPH na vydaných dokladech: režimy, supplier_vat_status, částky v Kč';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE document ADD vat_total_native NUMERIC(15, 2) DEFAULT NULL, ADD supplier_vat_status ENUM(\'none\', \'identified\', \'payer\') DEFAULT \'none\' NOT NULL, CHANGE vat_mode vat_mode ENUM(\'none\', \'with_vat\', \'reverse_charge\', \'eu_reverse_charge\', \'outside_scope\', \'exempt\') DEFAULT \'none\' NOT NULL');
		$this->addSql('ALTER TABLE document_vat_summary ADD base_native NUMERIC(15, 2) DEFAULT NULL, ADD vat_native NUMERIC(15, 2) DEFAULT NULL');
		$this->addSql("UPDATE document SET supplier_vat_status = 'payer' WHERE direction = 'issued' AND supplier_vat_payer = 1");
	}

	public function down(Schema $schema): void
	{
		$this->addSql("UPDATE document SET vat_mode = 'none' WHERE vat_mode NOT IN ('none', 'with_vat')");
		$this->addSql('ALTER TABLE document DROP vat_total_native, DROP supplier_vat_status, CHANGE vat_mode vat_mode ENUM(\'none\', \'with_vat\') DEFAULT \'none\' NOT NULL');
		$this->addSql('ALTER TABLE document_vat_summary DROP base_native, DROP vat_native');
	}
}
