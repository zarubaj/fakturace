<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Velikost loga v PDF: nastavení firmy a snapshot dokladu (dosavadní doklady velké = beze změny). */
final class Version20261225090000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Velikost loga na faktuře (firma, snapshot dokladu)';
	}

	public function up(Schema $schema): void
	{
		$this->addSql("ALTER TABLE company ADD logo_size ENUM('small', 'medium', 'large') DEFAULT 'large' NOT NULL");
		$this->addSql("ALTER TABLE document ADD supplier_logo_size ENUM('small', 'medium', 'large') DEFAULT 'large' NOT NULL");
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE document DROP supplier_logo_size');
		$this->addSql('ALTER TABLE company DROP logo_size');
	}
}
