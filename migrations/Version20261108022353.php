<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Zabezpečení přihlášení: TOTP (zašifrovaný klíč, poslední použitý krok) a záložní kódy, passkey (WebAuthn).
 */
final class Version20261108022353 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'Dvoufázové ověření (TOTP, záložní kódy) a passkey';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TABLE user_passkey (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, credential_id VARCHAR(255) NOT NULL, record LONGTEXT NOT NULL, name VARCHAR(100) NOT NULL, last_used_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, user_id BIGINT UNSIGNED NOT NULL, UNIQUE INDEX UNIQ_58882A762558A7A5 (credential_id), INDEX IDX_58882A76A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('CREATE TABLE user_recovery_code (id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL, code_hash VARCHAR(64) NOT NULL, used_at DATETIME DEFAULT NULL, user_id BIGINT UNSIGNED NOT NULL, INDEX IDX_C203A8D4A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci`');
		$this->addSql('ALTER TABLE user_passkey ADD CONSTRAINT FK_58882A76A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE user_recovery_code ADD CONSTRAINT FK_C203A8D4A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');
		$this->addSql('ALTER TABLE user ADD totp_secret VARCHAR(255) DEFAULT NULL, ADD totp_enabled_at DATETIME DEFAULT NULL, ADD totp_last_step BIGINT UNSIGNED DEFAULT NULL, ADD passkey_handle VARCHAR(64) DEFAULT NULL');
		$this->addSql('CREATE UNIQUE INDEX UNIQ_8D93D649A596075C ON user (passkey_handle)');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE user_passkey DROP FOREIGN KEY FK_58882A76A76ED395');
		$this->addSql('ALTER TABLE user_recovery_code DROP FOREIGN KEY FK_C203A8D4A76ED395');
		$this->addSql('DROP TABLE user_passkey');
		$this->addSql('DROP TABLE user_recovery_code');
		$this->addSql('DROP INDEX UNIQ_8D93D649A596075C ON user');
		$this->addSql('ALTER TABLE user DROP totp_secret, DROP totp_enabled_at, DROP totp_last_step, DROP passkey_handle');
	}
}
