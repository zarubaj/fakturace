<?php

/**
 * Zabezpečení přihlášení: TOTP (zapnutí po ověření kódu, heslo pak vyžaduje druhý krok, tolerance ±30 s, kód
 * nejde použít znovu, záložní kódy jednorázově, rate limit, vypnutí heslem, klíč v DB zašifrovaný) a passkey
 * (registrace, přihlášení, aktualizace záznamu, cizí / neznámý / odebraný passkey). WebAuthn kryptografii
 * ověřuje E2E test s virtuálním authenticatorem, tady je ceremonie nahrazená. Přidání passkey vyžaduje heslo;
 * rate limit veřejné registrace na IP.
 */

declare(strict_types=1);

use App\Application\Account\AddPasskeyHandler;
use App\Application\Account\AuthenticateHandler;
use App\Application\Account\CompleteTotpLoginHandler;
use App\Application\Account\DisableTotpHandler;
use App\Application\Account\EnableTotpHandler;
use App\Application\Account\PasskeyCeremony;
use App\Application\Account\PasskeyChallenge;
use App\Application\Account\PasskeyLoginHandler;
use App\Application\Account\PasskeyRelyingParty;
use App\Application\Account\RegenerateRecoveryCodesHandler;
use App\Application\Account\RemovePasskeyHandler;
use App\Application\Account\SecurityQuery;
use App\Application\Account\StartPasskeyRegistrationHandler;
use App\Application\Account\StartTotpSetupHandler;
use App\Application\Account\VerifiedPasskey;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use Doctrine\ORM\EntityManagerInterface;
use OTPHP\TOTP;
use Symfony\Component\Clock\MockClock;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$ctx = $s->newTenant('Petr Bezpečný');
$email = $s->get(App\Application\Account\AccountQuery::class)->user((int) $ctx->userId)['email'];
$auth = $s->get(AuthenticateHandler::class);
$complete = $s->get(CompleteTotpLoginHandler::class);
$now = static fn(): int => $s->clock()->now()->getTimestamp();

// --- TOTP ---
$setup = $s->get(StartTotpSetupHandler::class)->handle($ctx, 'Fakturace');
Assert::match('~^otpauth://totp/Fakturace:' . preg_quote($email, '~') . '\?.*\bsecret=' . str_replace(' ', '', $setup->secret) . '\b~', urldecode($setup->uri));
Assert::contains('issuer=Fakturace', $setup->uri);
Assert::contains('<svg', $setup->qrSvg);
Assert::notContains('<?xml', $setup->qrSvg);
// zobrazení po chybném kódu znovu použije rozpracovaný klíč
Assert::same($setup->secret, $s->get(StartTotpSetupHandler::class)->handle($ctx, 'Fakturace', $setup->sealedSecret)->secret);
$app = TOTP::createFromSecret(str_replace(' ', '', $setup->secret), new MockClock);
$code = static fn(int $offset = 0): string => $app->at($now() + $offset);

$enable = $s->get(EnableTotpHandler::class);
Assert::exception(fn() => $enable->handle($ctx, $setup->sealedSecret, $code() === '000000' ? '111111' : '000000', 'heslo-heslo-123'), ValidationFailed::class);
// bez zapnutí se heslem přihlásí rovnou
Assert::false($auth->handle($email, 'heslo-heslo-123', '10.1.0.1')->totpRequired);
// bez správného hesla TOTP nezapne ani platný kód (ukradená session)
Assert::exception(fn() => $enable->handle($ctx, $setup->sealedSecret, $code(), 'spatne-heslo'), ValidationFailed::class);
$recovery = $enable->handle($ctx, $setup->sealedSecret, $code(), 'heslo-heslo-123');
Assert::count(10, $recovery);
Assert::match('~^[a-z0-9]{5}-[a-z0-9]{5}$~', $recovery[0]);
Assert::exception(fn() => $enable->handle($ctx, $setup->sealedSecret, $code(), 'heslo-heslo-123'), DomainError::class, 'totp.already_enabled');
$security = $s->get(SecurityQuery::class)->handle($ctx);
Assert::true($security->totpEnabled);
Assert::same(10, $security->recoveryCodesLeft);

// klíč v DB není čitelný
$conn = $s->get(EntityManagerInterface::class)->getConnection();
$stored = (string) $conn->fetchOne('SELECT totp_secret FROM user WHERE id = ?', [$ctx->userId]);
Assert::true(str_starts_with($stored, 'v1:'));
Assert::notContains(str_replace(' ', '', $setup->secret), $stored);

// heslo → druhý krok; kód použitý při zapnutí (stejný krok) nejde znovu
$pending = $auth->handle($email, 'heslo-heslo-123', '10.1.0.1');
Assert::true($pending->totpRequired);
Assert::same([], $pending->accountIds);
Assert::exception(fn() => $complete->handle($pending->userId, $code(), '10.1.0.1'), DomainError::class, 'auth.totp_invalid');
// další krok (posun času o 30 s) projde, i s mezerou uprostřed
$s->clock()->set($s->clock()->now()->modify('+30 seconds'));
$next = $code();
$user = $complete->handle($pending->userId, substr($next, 0, 3) . ' ' . substr($next, 3), '10.1.0.1');
Assert::same([$ctx->accountId], $user->accountIds);
Assert::exception(fn() => $complete->handle($pending->userId, $next, '10.1.0.1'), DomainError::class, 'auth.totp_invalid');
// tolerance jednoho kroku (hodiny telefonu napřed)
$s->clock()->set($s->clock()->now()->modify('+60 seconds'));
Assert::same($ctx->userId, $complete->handle($pending->userId, $code(30), '10.1.0.1')->userId);
// souběh: krok mezitím spotřeboval jiný požadavek, tento má uživatele v paměti se starým stavem → zámek a odmítnutí
$s->clock()->set($s->clock()->now()->modify('+90 seconds'));
$raceCode = $code();
$s->get(App\Model\Account\AccountRepository::class)->getUser((int) $ctx->userId); // v identity mapě
$conn->executeStatement('UPDATE user SET totp_last_step = ? WHERE id = ?', [intdiv($now(), 30), $ctx->userId]);
Assert::exception(fn() => $complete->handle($pending->userId, $raceCode, '10.1.0.1'), DomainError::class, 'auth.totp_invalid');

// záložní kód jednou (bez ohledu na velikost písmen a pomlčku)
Assert::same($ctx->userId, $complete->handle($pending->userId, strtoupper(str_replace('-', '', $recovery[0])), '10.1.0.2')->userId);
Assert::exception(fn() => $complete->handle($pending->userId, $recovery[0], '10.1.0.2'), DomainError::class, 'auth.totp_invalid');
Assert::same(9, $s->get(SecurityQuery::class)->handle($ctx)->recoveryCodesLeft);

// nové záložní kódy (heslem) – staré přestanou platit
Assert::exception(fn() => $s->get(RegenerateRecoveryCodesHandler::class)->handle($ctx, 'spatne'), ValidationFailed::class);
$fresh = $s->get(RegenerateRecoveryCodesHandler::class)->handle($ctx, 'heslo-heslo-123');
Assert::exception(fn() => $complete->handle($pending->userId, $recovery[1], '10.1.0.3'), DomainError::class, 'auth.totp_invalid');
Assert::same($ctx->userId, $complete->handle($pending->userId, $fresh[0], '10.1.0.3')->userId);

// rate limit: 10 chybných kódů → blokace i se správným kódem
for ($i = 0; $i < 10; $i++) {
	Assert::exception(fn() => $complete->handle($pending->userId, '000000', '10.1.0.4'), DomainError::class);
}
$s->clock()->set($s->clock()->now()->modify('+30 seconds'));
Assert::exception(fn() => $complete->handle($pending->userId, $code(), '10.1.0.4'), DomainError::class, 'auth.throttled');
$s->clock()->set($s->clock()->now()->modify('+16 minutes'));
Assert::same($ctx->userId, $complete->handle($pending->userId, $code(), '10.1.0.4')->userId);

// vypnutí heslem
Assert::exception(fn() => $s->get(DisableTotpHandler::class)->handle($ctx, 'spatne'), ValidationFailed::class);
$s->get(DisableTotpHandler::class)->handle($ctx, 'heslo-heslo-123');
Assert::false($auth->handle($email, 'heslo-heslo-123', '10.1.0.5')->totpRequired);
Assert::same(0, (int) $conn->fetchOne('SELECT COUNT(*) FROM user_recovery_code WHERE user_id = ?', [$ctx->userId]));

// správce: user:totp-reset vypne TOTP (heslo pak stačí)
$enableAgain = $s->get(StartTotpSetupHandler::class)->handle($ctx, 'Fakturace');
$s->clock()->set($s->clock()->now()->modify('+30 seconds'));
$s->get(EnableTotpHandler::class)->handle($ctx, $enableAgain->sealedSecret, TOTP::createFromSecret(str_replace(' ', '', $enableAgain->secret), new MockClock)->at($now()), 'heslo-heslo-123');
$reset = new Symfony\Component\Console\Tester\CommandTester($s->get(App\Infrastructure\Console\UserTotpResetCommand::class));
Assert::same(0, $reset->execute(['--email' => $email]));
Assert::contains('je vypnuté', $reset->getDisplay());
Assert::false($auth->handle($email, 'heslo-heslo-123', '10.1.0.6')->totpRequired);
Assert::same(1, $reset->execute(['--email' => 'nikdo@example.invalid']));

// --- passkey (ceremonie nahrazená: credential JSON {"id": …, "user": handle}) ---
$ceremony = new class implements PasskeyCeremony {
	/** @var list<string> */
	public array $excluded = [];

	public string $handle = '';


	public function registrationOptions(PasskeyRelyingParty $rp, string $userHandle, string $userName, string $displayName, array $excludeCredentialIds): PasskeyChallenge
	{
		$this->excluded = $excludeCredentialIds;
		$this->handle = $userHandle;
		return new PasskeyChallenge(['rp' => ['id' => $rp->id], 'user' => ['name' => $userName]], 'reg-state');
	}


	public function verifyRegistration(PasskeyRelyingParty $rp, string $state, string $credentialJson): VerifiedPasskey
	{
		$data = json_decode($credentialJson, true);
		if ($state !== 'reg-state' || !is_array($data)) {
			throw new DomainError('passkey.invalid');
		}
		return new VerifiedPasskey((string) $data['id'], '{"counter":0}');
	}


	public function loginOptions(PasskeyRelyingParty $rp): PasskeyChallenge
	{
		return new PasskeyChallenge(['rpId' => $rp->id], 'login-state');
	}


	public function credentialIdOf(string $credentialJson): ?string
	{
		return json_decode($credentialJson, true)['id'] ?? null;
	}


	public function verifyLogin(PasskeyRelyingParty $rp, string $state, string $credentialJson, string $record, string $userHandle): string
	{
		$data = json_decode($credentialJson, true);
		if ($state !== 'login-state' || ($data['user'] ?? null) !== $userHandle) {
			throw new DomainError('passkey.invalid');
		}
		return (string) json_encode(['counter' => json_decode($record, true)['counter'] + 1]);
	}
};
$make = static fn(string $class) => $s->container->createInstance($class, ['ceremony' => $ceremony]);
$rp = new PasskeyRelyingParty('fakturace.test', 'https://fakturace.test', 'Fakturace');

$start = $make(StartPasskeyRegistrationHandler::class);
$start->handle($ctx, $rp);
$handle = $ceremony->handle;
Assert::match('~^[A-Za-z0-9_-]{43}$~', $handle);
$start->handle($ctx, $rp);
Assert::same($handle, $ceremony->handle);

$add = $make(AddPasskeyHandler::class);
Assert::exception(fn() => $add->handle($ctx, $rp, 'reg-state', '{"id":"cred-a"}', ' ', 'heslo-heslo-123'), ValidationFailed::class);
Assert::exception(fn() => $add->handle($ctx, $rp, 'jiny-stav', '{"id":"cred-a"}', 'Notebook', 'heslo-heslo-123'), DomainError::class, 'passkey.invalid');
// bez správného hesla passkey nepřidá (uchycená session nestačí)
$e = Assert::exception(fn() => $add->handle($ctx, $rp, 'reg-state', '{"id":"cred-a"}', 'Notebook', 'spatne-heslo'), ValidationFailed::class);
Assert::same('password.invalid', $e->errors[0]->code);
$passkey = $add->handle($ctx, $rp, 'reg-state', '{"id":"cred-a"}', 'Notebook', 'heslo-heslo-123');
Assert::same('Notebook', $passkey->name);
Assert::null($passkey->lastUsedAt);
Assert::exception(fn() => $add->handle($ctx, $rp, 'reg-state', '{"id":"cred-a"}', 'Znovu', 'heslo-heslo-123'), DomainError::class, 'passkey.already_registered');
$start->handle($ctx, $rp);
Assert::same(['cred-a'], $ceremony->excluded);

// přihlášení: heslo ani TOTP se nevyžaduje, záznam credentialu se aktualizuje
$login = $make(PasskeyLoginHandler::class);
$byPasskey = $login->handle($rp, 'login-state', (string) json_encode(['id' => 'cred-a', 'user' => $handle]));
Assert::same($ctx->userId, $byPasskey->userId);
Assert::same([$ctx->accountId], $byPasskey->accountIds);
Assert::same('{"counter":1}', $conn->fetchOne('SELECT record FROM user_passkey WHERE credential_id = ?', ['cred-a']));
Assert::notNull($s->get(SecurityQuery::class)->handle($ctx)->passkeys[0]->lastUsedAt);
Assert::exception(fn() => $login->handle($rp, 'login-state', '{"id":"neznamy","user":"x"}'), DomainError::class, 'passkey.unknown');
Assert::exception(fn() => $login->handle($rp, 'login-state', '{"id":"cred-a","user":"cizi"}'), DomainError::class, 'passkey.invalid');
Assert::exception(fn() => $login->handle($rp, 'login-state', 'neni json'), DomainError::class, 'passkey.unknown');

// cizí uživatel passkey neodebere; po odebrání přihlášení nejde
$other = $s->newTenant('Cizí');
Assert::exception(fn() => $s->get(RemovePasskeyHandler::class)->handle($other, $passkey->id, 'heslo-heslo-123'), NotFound::class);
// odebrání potvrzuje heslo (ukradená session by majiteli odebrala způsob přihlášení)
$e = Assert::exception(fn() => $s->get(RemovePasskeyHandler::class)->handle($ctx, $passkey->id, 'spatne-heslo'), ValidationFailed::class);
Assert::same('password.invalid', $e->errors[0]->code);
$s->get(RemovePasskeyHandler::class)->handle($ctx, $passkey->id, 'heslo-heslo-123');
Assert::same([], $s->get(SecurityQuery::class)->handle($ctx)->passkeys);
Assert::exception(fn() => $login->handle($rp, 'login-state', (string) json_encode(['id' => 'cred-a', 'user' => $handle])), DomainError::class, 'passkey.unknown');

// rate limit veřejné registrace: 5 účtů z jedné IP za hodinu, jiná IP a seed / konzole (bez IP) bez omezení
$register = $s->get(App\Application\Account\RegisterAccountHandler::class);
$signup = static fn(string $email, ?string $ip) => $register->handle([
	'name' => 'Registrace', 'email' => $email, 'password' => 'heslo-heslo-123',
	'company' => ['name' => 'Registrace', 'ico' => '12345678', 'street' => 'Dlouhá 1', 'city' => 'Praha', 'zip' => '11000'],
], ip: $ip);
$ip = '203.0.113.' . random_int(1, 254);
$prefix = 'reg-' . bin2hex(random_bytes(3));
for ($i = 1; $i <= 5; $i++) {
	$signup("$prefix-$i@example.invalid", $ip);
}
Assert::exception(fn() => $signup("$prefix-6@example.invalid", $ip), DomainError::class, 'auth.registration_throttled');
Assert::null($s->get(App\Model\Account\AccountRepository::class)->findUserByEmail("$prefix-6@example.invalid"));
$signup("$prefix-7@example.invalid", '2001:db8::' . random_int(1, 9999));
$signup("$prefix-8@example.invalid", null);
$s->clock()->set($s->clock()->now()->modify('+61 minutes'));
$signup("$prefix-9@example.invalid", $ip);
