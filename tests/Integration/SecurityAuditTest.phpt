<?php

/**
 * Bezpečnostní chování (přihlášení, OAuth, registrace): limit pokusů zapsaný před ověřením
 * (úspěch se nepočítá, blokace i u správného hesla), potvrzení citlivé akce heslem se stejným limitem, změna hesla
 * a „odhlásit všude“ zneplatní OAuth tokeny uživatele (tokeny aplikací účtu ne), obsazený e-mail se počítá do limitu
 * registrace, registrační formulář jen v akci registrace.
 */

declare(strict_types=1);

use App\Application\Account\AuthenticateHandler;
use App\Application\Account\ChangePasswordHandler;
use App\Application\Account\DisableTotpHandler;
use App\Application\Account\LoginThrottle;
use App\Application\Account\LogoutEverywhereHandler;
use App\Application\Account\RegisterAccountHandler;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\DomainError;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-01 12:00:00');
$ctx = $s->newTenant('Petr Auditní');
$email = $s->get(App\Application\Account\AccountQuery::class)->user((int) $ctx->userId)['email'];
$password = 'heslo-heslo-123';
$auth = $s->get(AuthenticateHandler::class);
$throttle = $s->get(LoginThrottle::class);

// úspěšné přihlášení se do limitu nepočítá; 10 chybných → blokace; pokus se zapisuje před ověřením
for ($i = 0; $i < 12; $i++) {
	$auth->handle($email, $password, '10.1.0.1');
}
for ($i = 0; $i < 10; $i++) {
	Assert::exception(fn() => $auth->handle($email, 'spatne', '10.1.0.2'), DomainError::class, 'auth.invalid_credentials');
}
Assert::exception(fn() => $auth->handle($email, $password, '10.1.0.3'), DomainError::class, 'auth.throttled');
// „souběh“: další pokusy po vyčerpání limitu nic nepřidají a vrátí null (čítač s ID ≤ vlastnímu)
Assert::null($throttle->attempt($email, '10.1.0.4'));
$s->clock()->set('2026-03-01 12:20:00');
Assert::type('int', $throttle->attempt($email, '10.1.0.4'));
// neexistující e-mail: stejná chyba (a stejně drahé ověření hesla – fiktivní hash)
Assert::exception(fn() => $auth->handle('nikdo-' . $email, 'cokoli', '10.1.0.5'), DomainError::class, 'auth.invalid_credentials');
$throttle->clear($email);

// potvrzení heslem v přihlášené části: limit na e-mail, mimo transakci (chybný pokus zůstane zapsaný)
for ($i = 0; $i < 10; $i++) {
	Assert::exception(fn() => $s->get(DisableTotpHandler::class)->handle($ctx, 'spatne'), ValidationFailed::class);
}
Assert::exception(fn() => $s->get(ChangePasswordHandler::class)->handle($ctx, $password, 'nove-heslo-123'), DomainError::class, 'auth.throttled');
$s->clock()->set('2026-03-01 12:40:00');

// změna hesla: OAuth tokeny uživatele (authorization code) neplatí, token aplikace účtu (client credentials) ano
$http = new HttpCall($s->container);
$oauth = new OAuthHelper($s, $http);
$admin = $s->get(App\Application\OAuth\OAuthAdministration::class);
$app = $admin->saveClient($ctx, null, ['name' => 'Desktop', 'confidential' => false, 'redirectUris' => ['http://127.0.0.1/cb'], 'scopes' => ['contacts:read']]);
$userToken = fn(): array => $oauth->authorizationCode($ctx, $app['client']->clientId, 'http://127.0.0.1/cb', 'contacts:read')['json'];
$tokens = $userToken();
$cc = $oauth->clientCredentialsToken($ctx, ['contacts:read']);
Assert::same(200, $http->rest('GET', '/contacts', $tokens['access_token'])['status']);
$s->get(ChangePasswordHandler::class)->handle($ctx, $password, 'nove-heslo-123');
Assert::same(401, $http->rest('GET', '/contacts', $tokens['access_token'])['status']);
Assert::true($http->oauth('token', ['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh_token'], 'client_id' => $app['client']->clientId])['status'] >= 400);
Assert::same(200, $http->rest('GET', '/contacts', $cc)['status']);

// odhlásit všude: totéž
$tokens = $userToken();
Assert::same(200, $http->rest('GET', '/contacts', $tokens['access_token'])['status']);
$s->get(LogoutEverywhereHandler::class)->handle($ctx);
Assert::same(401, $http->rest('GET', '/contacts', $tokens['access_token'])['status']);
Assert::same(200, $http->rest('GET', '/contacts', $cc)['status']);

// registrace: obsazený e-mail se počítá do limitu IP (jinak neomezené zjišťování registrovaných adres)
$register = $s->get(RegisterAccountHandler::class);
$input = fn(string $mail): array => ['name' => 'X', 'email' => $mail, 'password' => 'heslo-heslo-123', 'company' => ['name' => 'X', 'ico' => '12345678', 'street' => 'Dlouhá 1', 'city' => 'Praha', 'zip' => '11000']];
for ($i = 0; $i < 5; $i++) {
	$e = Assert::exception(fn() => $register->handle($input($email), ip: '10.9.9.9'), ValidationFailed::class);
	Assert::same('user.email_taken', $e->errors[0]->code);
}
Assert::exception(fn() => $register->handle($input($email), ip: '10.9.9.9'), DomainError::class, 'auth.registration_throttled');

// odemčení zamčeného dokladu: samotné mail:send nestačí (odemčení ruší neměnnost), nutné i invoices:write
$mailOnly = new App\Application\Shared\TenantContext($ctx->accountId, $ctx->userId, $ctx->companyId, App\Model\Audit\AuditChannel::Api, 'klient', ['mail:send']);
Assert::exception(fn() => $s->get(App\Application\Invoice\UnlockInvoiceHandler::class)->handle($mailOnly, 1), App\Application\Shared\Forbidden::class, 'auth.scope_missing');
