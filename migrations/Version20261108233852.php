<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Opravný daňový doklad: důvod opravy na dokladu a výchozí řada OD {YY}41{NNNNNN}
 * pro stávající firmy (nové ji dostanou v CompanyDefaults).
 */
final class Version20261108233852 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Opravný daňový doklad: correction_reason, řada OD';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE document ADD correction_reason VARCHAR(255) DEFAULT NULL');
		$this->addSql("INSERT INTO number_series (company_id, document_type, code, name, format, reset_period, is_default, active, direction, created_at, updated_at)
			SELECT c.id, 'correction', 'OD', 'Opravné daňové doklady', '{YY}41{NNNNNN}', 'year', 1, 1, 'issued', NOW(), NOW() FROM company c
			WHERE NOT EXISTS (SELECT 1 FROM number_series s WHERE s.company_id = c.id AND s.document_type = 'correction')");
	}

	public function down(Schema $schema): void
	{
		$this->addSql("DELETE s FROM number_series s WHERE s.document_type = 'correction' AND s.code = 'OD'
			AND NOT EXISTS (SELECT 1 FROM document d WHERE d.number_series_id = s.id)");
		$this->addSql('ALTER TABLE document DROP correction_reason');
	}
}
