<?php

declare(strict_types=1);

namespace App;

use Nette\Bootstrap\Configurator;


final class Bootstrap
{
	/** proměnné, které jdou předat souborem (X_FILE) – Docker / Swarm secrets */
	public const array SecretVariables = ['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'];


	/**
	 * Konfigurace: config/common.neon, services.neon, local.neon (necommitovaný; v produkčním Docker image
	 * chybí – nahrazuje ho config/docker.neon z proměnných prostředí) a nakonec soubory z proměnné APP_CONFIG
	 * (cesty oddělené čárkou, relativně ke kořeni repozitáře). Proměnné prostředí jsou v konfiguraci jako %env.X%.
	 */
	public static function boot(): Configurator
	{
		$rootDir = dirname(__DIR__);
		$configurator = new Configurator;

		// var/ je v gitu prázdný – adresáře logů, temp a session (common.neon, e2e.neon) založit při startu
		foreach (['log', 'temp', 'sessions', 'e2e-sessions'] as $dir) {
			@mkdir($rootDir . '/var/' . $dir, 0o775);
		}
		$configurator->setDebugMode(getenv('NETTE_DEBUG') === '1');
		$configurator->enableTracy($rootDir . '/var/log');
		self::tolerateVendorDeprecations($rootDir . '/vendor/');
		$configurator->setTempDirectory($rootDir . '/var/temp');
		$configurator->addStaticParameters([
			'rootDir' => $rootDir,
			'wwwDir' => $rootDir . '/www',
			'logDir' => $rootDir . '/var/log',
		]);

		foreach (self::secretsFromFiles(getenv()) as $name => $value) {
			putenv("$name=$value");
		}
		$configurator->addDynamicParameters(['env' => getenv()]);

		foreach (self::configFiles($rootDir) as $file) {
			$configurator->addConfig($file);
		}

		return $configurator;
	}


	/**
	 * Docker / Swarm secrets: proměnná X_FILE (X ze SecretVariables) s cestou k souboru doplní X jeho obsahem
	 * (bez koncového konce řádku), pokud X není nastavená nebo je prázdná – např. DB_PASSWORD_FILE=/run/secrets/db.
	 * V PHP, ne v entrypointu, aby hodnotu viděl i `docker exec … bin/console`. Nečitelný soubor = chyba.
	 * @param array<string, string> $env
	 * @return array<string, string>
	 */
	public static function secretsFromFiles(array $env): array
	{
		$values = [];
		foreach (self::SecretVariables as $base) {
			$path = $env[$base . '_FILE'] ?? '';
			if ($path === '' || ($env[$base] ?? '') !== '') {
				continue;
			}
			$content = @file_get_contents($path);
			if ($content === false) {
				throw new \RuntimeException("{$base}_FILE: soubor $path nejde přečíst.");
			}
			$values[$base] = rtrim($content, "\r\n");
		}
		return $values;
	}


	/**
	 * PHP 8.6 deprekuje funkce, které knihovny ještě volají (spl_object_hash v nettrine/orm a doctrine/dbal…);
	 * strict mode Tracy (Configurator::enableTracy) by z takové deprekace udělal výjimku a aplikace by v debug
	 * režimu i v testech nenastartovala. Ignorují se jen deprekace jazyka (E_DEPRECATED) vzniklé v souborech
	 * vendor/ – deprekace ve vlastním kódu i E_USER_DEPRECATED (upozornění knihoven na naše volání) zůstávají přísné.
	 */
	private static function tolerateVendorDeprecations(string $vendorDir): void
	{
		$previous = null;
		$previous = set_error_handler(static function (int $severity, string $message, string $file = '', int $line = 0) use (&$previous, $vendorDir): bool {
			if ($severity === E_DEPRECATED && str_starts_with($file, $vendorDir)) {
				return true;
			}

			return is_callable($previous) && (bool) $previous($severity, $message, $file, $line);
		});
	}


	/** @return list<string> */
	public static function configFiles(string $rootDir): array
	{
		$configDir = $rootDir . '/config';
		$files = [$configDir . '/common.neon', $configDir . '/services.neon'];

		$appConfig = (string) getenv('APP_CONFIG');
		if (is_file($configDir . '/local.neon')) {
			$files[] = $configDir . '/local.neon';
		} elseif ($appConfig === '') {
			throw new \RuntimeException("Chybí $configDir/local.neon – zkopírujte config/local.example.neon (nebo nastavte APP_CONFIG).");
		}

		foreach (explode(',', $appConfig) as $file) {
			if (trim($file) !== '') {
				$files[] = $rootDir . '/' . trim($file);
			}
		}

		return $files;
	}
}
