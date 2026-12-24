<?php

/**
 * Bootstrap::secretsFromFiles – Docker / Swarm secrets přes X_FILE: jen proměnné aplikace, nastavená neprázdná
 * hodnota má přednost, koncový konec řádku se ořízne, nečitelný soubor je chyba (raději nenastartovat).
 */

declare(strict_types=1);

use App\Bootstrap;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$dir = sys_get_temp_dir() . '/fakturace-secrets-' . getmypid();
@mkdir($dir);
file_put_contents("$dir/db", "tajne heslo\n");
file_put_contents("$dir/user", 'fakturace');

Assert::same(
	['DB_USER' => 'fakturace', 'DB_PASSWORD' => 'tajne heslo'],
	Bootstrap::secretsFromFiles(['DB_PASSWORD_FILE' => "$dir/db", 'DB_USER_FILE' => "$dir/user", 'DB_PASSWORD' => '']),
);
// přímo nastavená hodnota má přednost; jiné *_FILE (APACHE_PID_FILE …) se ignorují
Assert::same([], Bootstrap::secretsFromFiles(['DB_PASSWORD_FILE' => "$dir/db", 'DB_PASSWORD' => 'x', 'APACHE_PID_FILE' => '/nic']));
Assert::exception(fn() => Bootstrap::secretsFromFiles(['DB_PASSWORD_FILE' => "$dir/neexistuje"]), RuntimeException::class, '~DB_PASSWORD_FILE~');

unlink("$dir/db");
unlink("$dir/user");
rmdir($dir);
