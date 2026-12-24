<?php

// make e2e: DB fakturace_e2e znovu z migrací + demo data (spouští se v kontejneru app-e2e s APP_CONFIG=config/e2e.neon)
declare(strict_types=1);

require __DIR__ . '/../../vendor/autoload.php';

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\MigratorConfiguration;

$container = App\Bootstrap::boot()->createContainer();
$connection = $container->getByType(Connection::class);
$params = $connection->getParams();
if (($params['dbname'] ?? '') !== 'fakturace_e2e') {
	fwrite(STDERR, "Odmítnuto: reset jen pro DB fakturace_e2e (APP_CONFIG=config/e2e.neon).\n");
	exit(1);
}
$server = DriverManager::getConnection(['driver' => 'pdo_mysql', 'host' => (string) $params['host'], 'port' => (int) ($params['port'] ?? 3306),
	'user' => (string) $params['user'], 'password' => (string) $params['password']]);
$server->executeStatement('DROP DATABASE IF EXISTS fakturace_e2e');
$server->executeStatement('CREATE DATABASE fakturace_e2e CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci');
$connection->close();

$factory = $container->getByType(DependencyFactory::class);
$factory->getMetadataStorage()->ensureInitialized();
$plan = $factory->getMigrationPlanCalculator()->getPlanUntilVersion($factory->getVersionAliasResolver()->resolveVersionAlias('latest'));
$factory->getMigrator()->migrate($plan, new MigratorConfiguration);
$connection->close();

$container->getByType(App\Infrastructure\OAuth\OAuthServerFactory::class)->generateKeys();
Nette\Utils\FileSystem::delete(__DIR__ . '/../../var/e2e-storage');
$seeder = $container->getByType(App\Infrastructure\Fixture\DemoSeeder::class);
$seeder->seed();
// druhý účet s historií (faktury, výdaje, platby za 12 měsíců) jen pro screenshoty nápovědy
$seeder->seed(12, App\Infrastructure\Fixture\DemoSeeder::HistoryEmail);
echo "DB fakturace_e2e připravená (demo@example.invalid, demo-historie@example.invalid / demo-heslo-123).\n";
