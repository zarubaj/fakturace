<?php

/** Účet: user:add přidá druhého uživatele (dočasné heslo), přihlášení, rate limit 10 pokusů, změna hesla, odhlášení všude. */

declare(strict_types=1);

use App\Application\Account\AccountQuery;
use App\Application\Account\AuthenticateHandler;
use App\Application\Account\ChangePasswordHandler;
use App\Application\Shared\ValidationFailed;
use App\Infrastructure\Console\UserAddCommand;
use App\Model\Shared\DomainError;
use Symfony\Component\Console\Tester\CommandTester;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$ctx = $s->newTenant();
$email = 'druhy-' . bin2hex(random_bytes(4)) . '@example.invalid';

$command = new CommandTester($s->get(UserAddCommand::class));
Assert::same(0, $command->execute(['--account' => (string) $ctx->accountId, '--email' => $email]));
Assert::match('~Dočasné heslo: (\S+)~', $command->getDisplay());
preg_match('~Dočasné heslo: (\S+)~', $command->getDisplay(), $m);
$password = $m[1];
Assert::same(1, $command->execute(['--account' => (string) $ctx->accountId, '--email' => $email]));

$auth = $s->get(AuthenticateHandler::class);
$user = $auth->handle($email, $password, '10.0.0.1');
Assert::same([$ctx->accountId], $user->accountIds);
Assert::count(2, $s->get(AccountQuery::class)->members($ctx));

// rate limit: 10 neúspěšných pokusů na e-mail → blokace i se správným heslem
for ($i = 0; $i < 10; $i++) {
	Assert::exception(fn() => $auth->handle($email, 'spatne-heslo', '10.0.0.2'), DomainError::class, 'auth.invalid_credentials');
}
Assert::exception(fn() => $auth->handle($email, $password, '10.0.0.3'), DomainError::class, 'auth.throttled');
$s->clock()->set($s->clock()->now()->modify('+16 minutes'));
$auth->handle($email, $password, '10.0.0.3');

// změna hesla zvýší verzi session (ostatní přihlášení neplatí)
$ctx2 = new App\Application\Shared\TenantContext($ctx->accountId, $user->userId, null, App\Model\Audit\AuditChannel::Web);
Assert::exception(fn() => $s->get(ChangePasswordHandler::class)->handle($ctx2, 'spatne', 'nove-heslo-123'), ValidationFailed::class);
$version = $s->get(ChangePasswordHandler::class)->handle($ctx2, $password, 'nove-heslo-123');
Assert::true($version > $user->sessionVersion);
Assert::same($version, $auth->handle($email, 'nove-heslo-123', '10.0.0.4')->sessionVersion);
