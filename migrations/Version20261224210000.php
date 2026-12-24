<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Daň z příjmů a pojistné: směr „příjem i výdaj“ – vratka daně nebo přeplatek pojistného je příchozí pohyb stejné
 * kategorie. Kategorie zařazené do skupiny se nemění (směr dědí ze skupiny).
 */
final class Version20261224210000 extends AbstractMigration
{
	private const string Where = "code IN ('income_tax', 'insurance_social', 'insurance_health') AND parent_id IS NULL";


	public function getDescription(): string
	{
		return 'Kategorie daň z příjmů a pojistné pro příjem i výdaj (vratky)';
	}

	public function up(Schema $schema): void
	{
		$this->addSql("UPDATE finance_category SET direction = 'both' WHERE direction = 'expense' AND " . self::Where);
	}

	public function down(Schema $schema): void
	{
		$this->addSql("UPDATE finance_category SET direction = 'expense' WHERE direction = 'both' AND " . self::Where);
	}
}
