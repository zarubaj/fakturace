<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Úhrada výzvy k úhradě a faktura z ní: vyřízení výzvy (čas, uhrazená částka – platby přejdou na fakturu)
 * a nastavení firmy „po úhradě výzvy automaticky vystavit fakturu“ (výchozí zapnuto).
 */
final class Version20261108185707 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Výzvy k úhradě: vyřízení fakturou, automatická faktura po úhradě';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE company ADD proforma_auto_invoice TINYINT DEFAULT 1 NOT NULL');
		$this->addSql('ALTER TABLE document ADD settled_at DATETIME DEFAULT NULL, ADD settled_amount NUMERIC(15, 2) DEFAULT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE company DROP proforma_auto_invoice');
		$this->addSql('ALTER TABLE document DROP settled_at, DROP settled_amount');
	}
}
