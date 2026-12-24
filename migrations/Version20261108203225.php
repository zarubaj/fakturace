<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Pravidelné doklady: parametry textu poslední chyby šablony (např. jméno neaktivního odběratele). */
final class Version20261108203225 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Pravidelné doklady: parametry poslední chyby';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE recurring_document ADD last_error_params JSON DEFAULT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE recurring_document DROP last_error_params');
	}
}
