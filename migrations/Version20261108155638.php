<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Rate limit veřejné registrace: tabulka registration_attempt (IP a čas založení účtu). */
final class Version20261108155638 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Rate limit registrace';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE registration_attempt (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, ip VARCHAR(45) NOT NULL, attempted_at DATETIME NOT NULL, INDEX IDX_589D57C0A5E3B32DF14212C1 (ip, attempted_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('DROP TABLE registration_attempt');
	}
}
