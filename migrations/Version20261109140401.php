<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Logo firmy v PDF: company.logo_file_id dostane cizí klíč na stored_file, doklad snapshot loga dodavatele
 * (supplier_logo_file_id) – regenerace PDF tak kreslí logo platné v okamžiku vystavení.
 */
final class Version20261109140401 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Logo firmy a snapshot loga na dokladu';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE company ADD CONSTRAINT FK_4FBF094FA7E1931C FOREIGN KEY (logo_file_id) REFERENCES stored_file (id) ON DELETE SET NULL');
		$this->addSql('CREATE INDEX IDX_4FBF094FA7E1931C ON company (logo_file_id)');
		$this->addSql('ALTER TABLE document ADD supplier_logo_file_id BIGINT UNSIGNED DEFAULT NULL');
		$this->addSql('ALTER TABLE document ADD CONSTRAINT FK_D8698A76CD880445 FOREIGN KEY (supplier_logo_file_id) REFERENCES stored_file (id) ON DELETE SET NULL');
		$this->addSql('CREATE INDEX IDX_D8698A76CD880445 ON document (supplier_logo_file_id)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE company DROP FOREIGN KEY FK_4FBF094FA7E1931C');
		$this->addSql('DROP INDEX IDX_4FBF094FA7E1931C ON company');
		$this->addSql('ALTER TABLE document DROP FOREIGN KEY FK_D8698A76CD880445');
		$this->addSql('DROP INDEX IDX_D8698A76CD880445 ON document');
		$this->addSql('ALTER TABLE document DROP supplier_logo_file_id');
	}
}
