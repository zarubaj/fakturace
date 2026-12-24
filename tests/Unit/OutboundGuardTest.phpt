<?php

/**
 * OutboundGuard (SSRF přes CIMD a SMTP): privátní a vyhrazené sítě zakázané, výjimky z konfigurace (CIDR,
 * řetězec z proměnné prostředí), IPv6 v závorkách, localhost přes /etc/hosts; RegistrationSettings z ENV.
 */

declare(strict_types=1);

use App\Infrastructure\Network\OutboundBlocked;
use App\Infrastructure\Network\OutboundGuard;
use App\Presentation\Sign\RegistrationSettings;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$guard = new OutboundGuard;
foreach (['127.0.0.1', '10.0.0.5', '172.16.0.1', '172.31.255.255', '192.168.1.1', '169.254.169.254', '100.64.0.1', '0.0.0.0', '::1', '::', 'fd00::1', 'fe80::1', '::ffff:127.0.0.1',
	// IPv4-compatible, 6to4, lokální NAT64, Teredo
	'::127.0.0.1', '::7f00:1', '2002:7f00:1::', '64:ff9b:1::7f00:1', '2001:0:4136:e378::1'] as $ip) {
	Assert::false($guard->isAllowed($ip), $ip);
}
foreach (['8.8.8.8', '172.32.0.1', '1.1.1.1', '2a00:1450:4014:80d::200e'] as $ip) {
	Assert::true($guard->isAllowed($ip), $ip);
}
Assert::same('8.8.8.8', $guard->resolve('8.8.8.8'));
Assert::exception(fn() => $guard->resolve('169.254.169.254'), OutboundBlocked::class);
Assert::exception(fn() => $guard->resolve('[::1]'), OutboundBlocked::class);
Assert::exception(fn() => $guard->resolve('localhost'), OutboundBlocked::class);
Assert::exception(fn() => $guard->resolve(''), OutboundBlocked::class);

// povolené sítě z konfigurace (seznam) i z proměnné prostředí (řetězec), false = nenastavená proměnná
$dev = new OutboundGuard(['172.16.0.0/12', '::1']);
Assert::true($dev->isAllowed('172.20.0.3'));
Assert::true($dev->isAllowed('::1'));
Assert::false($dev->isAllowed('10.0.0.1'));
Assert::false($dev->isAllowed('169.254.169.254'));
Assert::same('::1', $dev->resolve('[::1]'));
$env = new OutboundGuard('10.0.0.25/32, 192.168.1.0/24');
Assert::true($env->isAllowed('10.0.0.25'));
Assert::false($env->isAllowed('10.0.0.26'));
Assert::true($env->isAllowed('192.168.1.200'));
Assert::false(new OutboundGuard(false)->isAllowed('10.0.0.25'));
Assert::exception(fn() => new OutboundGuard(['10.0.0.0/33']), InvalidArgumentException::class);
Assert::exception(fn() => new OutboundGuard('nesmysl'), InvalidArgumentException::class);

// REGISTRATION_ENABLED: nenastavená / prázdná / nečitelná = zapnuto
Assert::true(RegistrationSettings::fromEnv(false)->enabled);
Assert::true(RegistrationSettings::fromEnv('')->enabled);
Assert::true(RegistrationSettings::fromEnv('1')->enabled);
Assert::true(RegistrationSettings::fromEnv('ano?')->enabled);
Assert::false(RegistrationSettings::fromEnv('0')->enabled);
Assert::false(RegistrationSettings::fromEnv(' off ')->enabled);
Assert::false(RegistrationSettings::fromEnv('false')->enabled);
