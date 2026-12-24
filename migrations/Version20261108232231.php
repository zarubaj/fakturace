<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Kontakty: plátce DPH a nespolehlivý plátce z Registru plátců DPH. */
final class Version20261108232231 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Kontakty: vat_payer, vat_unreliable, vat_checked_at';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE contact ADD vat_payer TINYINT DEFAULT NULL, ADD vat_unreliable TINYINT DEFAULT NULL, ADD vat_checked_at DATETIME DEFAULT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE contact DROP vat_payer, DROP vat_unreliable, DROP vat_checked_at');
	}
}
