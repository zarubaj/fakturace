<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Párování odchozích plateb s přijatými doklady: stav pohybu „outgoing“ zaniká (odchozí pohyby se párují stejně jako
 * příchozí), nový stav „categorized“ (zařazení do kategorie bez dokladu); přepínač párování plateb kartou ve firmě.
 */
final class Version20261108140649 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Párování odchozích plateb, stav categorized, párování plateb kartou';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('ALTER TABLE bank_transaction CHANGE match_status match_status ENUM(\'unmatched\', \'partial\', \'matched\', \'ignored\', \'outgoing\', \'categorized\') DEFAULT \'unmatched\' NOT NULL');
		$this->addSql("UPDATE bank_transaction SET match_status = 'unmatched' WHERE match_status = 'outgoing'");
		$this->addSql('ALTER TABLE bank_transaction CHANGE match_status match_status ENUM(\'unmatched\', \'partial\', \'matched\', \'ignored\', \'categorized\') DEFAULT \'unmatched\' NOT NULL');
		$this->addSql('ALTER TABLE company ADD bank_card_auto_match TINYINT DEFAULT 1 NOT NULL');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE bank_transaction CHANGE match_status match_status ENUM(\'unmatched\', \'partial\', \'matched\', \'ignored\', \'outgoing\', \'categorized\') DEFAULT \'unmatched\' NOT NULL');
		$this->addSql("UPDATE bank_transaction SET match_status = IF(amount_amount < 0, 'outgoing', 'unmatched') WHERE match_status IN ('categorized') OR (amount_amount < 0 AND match_status = 'unmatched')");
		$this->addSql('ALTER TABLE bank_transaction CHANGE match_status match_status ENUM(\'unmatched\', \'partial\', \'matched\', \'ignored\', \'outgoing\') DEFAULT \'unmatched\' NOT NULL');
		$this->addSql('ALTER TABLE company DROP bank_card_auto_match');
	}
}
