<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Pravidelné doklady: režim DPH šablony a sazby položek. */
final class Version20261108230713 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Pravidelné doklady: vat_mode a vat_rate položek';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE recurring_document ADD vat_mode ENUM(\'none\', \'with_vat\', \'reverse_charge\', \'eu_reverse_charge\', \'outside_scope\', \'exempt\') DEFAULT NULL');
		$this->addSql('ALTER TABLE recurring_document_item ADD vat_rate VARCHAR(4) DEFAULT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE recurring_document DROP vat_mode');
		$this->addSql('ALTER TABLE recurring_document_item DROP vat_rate');
	}
}
