<?php

declare(strict_types=1);

namespace App\Tests\Toolkit;

use App\Bootstrap;
use App\Infrastructure\OAuth\OAuthServerFactory;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\MigratorConfiguration;
use Nette\DI\Container;
use Nette\Utils\FileSystem;
use Tester\Environment;


/**
 * DI kontejner pro integrační testy: konfigurace aplikace + config/test.neon, DB fakturace_test_<vlákno>
 * (založená z migrací jednou za běh vlákna), temp a úložiště v tests/temp/<vlákno>.
 * Data testů se neuklízí – každý test si zakládá vlastní účet (izolace tenantů).
 */
final class TestContainer
{
	public static function create(): Container
	{
		$thread = (int) (getenv(Environment::VariableThread) ?: 0);
		$rootDir = dirname(__DIR__, 2);
		$tempDir = $rootDir . "/tests/temp/$thread";
		FileSystem::createDir($tempDir);
		$dbName = "fakturace_test_$thread";

		$configurator = Bootstrap::boot();
		$configurator->setDebugMode(false);
		$configurator->setTempDirectory($tempDir);
		$configurator->addStaticParameters(['logDir' => $tempDir, 'storageDir' => $tempDir . '/storage']);
		$configurator->addConfig($rootDir . '/config/test.neon');
		$configurator->addConfig([
			'nettrine.dbal' => ['connections' => ['default' => ['dbname' => $dbName]]],
			'session' => ['savePath' => $tempDir],
		]);
		$container = $configurator->createContainer();
		self::prepareDatabase($container, $dbName, $tempDir);
		self::locked($rootDir . '/tests/temp/oauth-keys.lock', static fn() => $container->getByType(OAuthServerFactory::class)->generateKeys());
		return $container;
	}


	private static function prepareDatabase(Container $container, string $dbName, string $tempDir): void
	{
		if (!preg_match('~^fakturace_test_\d+$~D', $dbName)) {
			throw new \LogicException('Testy smí používat jen DB fakturace_test_N.');
		}
		// jednou za běh testů (značka s časem startu běhu Testeru)
		$marker = $tempDir . '/db-ready-' . (getenv('FAKTURACE_TEST_RUN') ?: 'manual');
		$connection = $container->getByType(Connection::class);
		if (is_file($marker)) {
			return;
		}
		self::locked($tempDir . '/db.lock', static function () use ($marker, $connection, $container, $dbName): void {
			if (!is_file($marker)) {
				self::createDatabase($container, $connection, $dbName, $marker);
			}
		});
	}


	/** zámek uvolněný hned po akci (Environment::lock drží až do konce procesu – blokoval by pomocné procesy) */
	private static function locked(string $file, callable $callback): void
	{
		$handle = fopen($file, 'c');
		\assert($handle !== false);
		flock($handle, LOCK_EX);
		try {
			$callback();
		} finally {
			flock($handle, LOCK_UN);
			fclose($handle);
		}
	}


	private static function createDatabase(Container $container, Connection $connection, string $dbName, string $marker): void
	{
		$params = $connection->getParams();
		$server = DriverManager::getConnection([
			'driver' => 'pdo_mysql',
			'host' => (string) ($params['host'] ?? 'mysql'),
			'port' => (int) ($params['port'] ?? 3306),
			'user' => (string) ($params['user'] ?? ''),
			'password' => (string) ($params['password'] ?? ''),
		]);
		$server->executeStatement("DROP DATABASE IF EXISTS `$dbName`");
		$server->executeStatement("CREATE DATABASE `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");
		$server->close();
		$connection->close();

		$factory = $container->getByType(DependencyFactory::class);
		$factory->getMetadataStorage()->ensureInitialized();
		$version = $factory->getVersionAliasResolver()->resolveVersionAlias('latest');
		$plan = $factory->getMigrationPlanCalculator()->getPlanUntilVersion($version);
		$factory->getMigrator()->migrate($plan, new MigratorConfiguration);
		// DDL transakci implicitně commitne – spojení začít znovu čisté
		$connection->close();
		FileSystem::write($marker, date('c'));
	}
}
