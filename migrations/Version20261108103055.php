<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Smazání vystavené faktury (soft delete): deleted_at a původní číslo (number se uvolní pro další doklad). */
final class Version20261108103055 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Soft delete vystavené faktury: deleted_at, deleted_number';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE document ADD deleted_at DATETIME DEFAULT NULL, ADD deleted_number VARCHAR(20) DEFAULT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE document DROP deleted_at, DROP deleted_number');
	}
}
