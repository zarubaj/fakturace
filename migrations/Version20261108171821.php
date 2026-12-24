<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Výzvy k úhradě: období plnění od–do na dokladu a výchozí řada
 * výzev VU ({YY}31{NNNNNN}) pro stávající firmy.
 */
final class Version20261108171821 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Výzvy k úhradě: období plnění, řada VU';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE document ADD period_from DATE DEFAULT NULL, ADD period_to DATE DEFAULT NULL');
		$this->addSql("INSERT INTO number_series (company_id, document_type, direction, code, name, format, reset_period, is_default, active, created_at, updated_at)
			SELECT c.id, 'proforma', 'issued', 'VU', 'Výzvy k úhradě', '{YY}31{NNNNNN}', 'year', 1, 1, NOW(), NOW()
			FROM company c WHERE NOT EXISTS (SELECT 1 FROM number_series s WHERE s.company_id = c.id AND s.document_type = 'proforma')");
	}

	public function down(Schema $schema): void
	{
		$this->addSql("DELETE s FROM number_series s WHERE s.document_type = 'proforma'
			AND NOT EXISTS (SELECT 1 FROM document d WHERE d.number_series_id = s.id)");
		$this->addSql('ALTER TABLE document DROP period_from, DROP period_to');
	}
}
