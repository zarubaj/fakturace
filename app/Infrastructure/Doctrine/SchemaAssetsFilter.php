<?php

declare(strict_types=1);

namespace App\Infrastructure\Doctrine;

use Doctrine\DBAL\Schema\AbstractAsset;


/**
 * Schéma porovnávané s mapováním bez tabulky migrací – jen pro příkazy porovnání schématu (migrations:diff,
 * orm:schema-tool:*, orm:validate-schema). Ostatní příkazy (hlavně migrations:migrate) tabulku vidět musí,
 * jinak by ji metadata storage považovala za neexistující a zkoušela ji založit znovu.
 */
final class SchemaAssetsFilter
{
	private const string MigrationsTable = 'doctrine_migration_versions';

	private readonly bool $active;


	/** @param list<string>|null $argv argumenty konzole (výchozí $_SERVER['argv']) */
	public function __construct(?array $argv = null)
	{
		$argv ??= PHP_SAPI === 'cli' ? array_values(array_map('strval', (array) ($_SERVER['argv'] ?? []))) : [];
		$command = '';
		foreach (array_slice($argv, 1) as $arg) {
			if (!str_starts_with($arg, '-')) {
				$command = $arg;
				break;
			}
		}
		$this->active = (bool) preg_match('~^(migrations:diff|orm:schema-tool:|orm:validate-schema)~', $command);
	}


	/** @param string|AbstractAsset<\Doctrine\DBAL\Schema\Name> $asset */
	public function __invoke(string|AbstractAsset $asset): bool
	{
		$name = $asset instanceof AbstractAsset ? $asset->getName() : $asset;
		return !$this->active || $name !== self::MigrationsTable;
	}
}
