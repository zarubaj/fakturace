<?php

/**
 * OAuth 2.1: Authorization Code + PKCE s registrovaným veřejným klientem i s CIMD klientem z povoleného zdroje,
 * CIMD mimo allowlist nebo bez přihlášení → invalid_client bez stažení metadat, token bez invoices:write
 * nevystaví fakturu (403), odvolání souhlasu zneplatní access i refresh token, rotace refresh tokenu,
 * client_credentials, revoke.
 */

declare(strict_types=1);

use App\Application\OAuth\OAuthAdministration;
use App\Tests\Toolkit\FakeCimdFetcher;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use League\OAuth2\Server\Exception\OAuthServerException;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$http = new HttpCall($s->container);
$oauth = new OAuthHelper($s, $http);
$admin = $s->get(OAuthAdministration::class);
$ctx = $s->newTenant();
$draft = $s->draft($ctx);
$company = $ctx->companyId();

// registrovaný veřejný klient: PKCE povinné, token jen s povolenými scopes
$client = $admin->saveClient($ctx, null, ['name' => 'Moje aplikace', 'redirectUris' => ['https://app.example.com/cb'], 'scopes' => ['invoices:read']])['client'];
$r = $oauth->authorizationCode($ctx, $client->clientId, 'https://app.example.com/cb', 'invoices:read');
Assert::same(200, $r['status']);
$readToken = (string) $r['json']['access_token'];
Assert::same(200, $http->rest('GET', "/companies/$company/invoices", $readToken)['status']);
// bez invoices:write nevystaví fakturu
$forbidden = $http->rest('POST', "/companies/$company/invoices/{$draft->id}/issue", $readToken, []);
Assert::same(403, $forbidden['status']);
Assert::same('auth.scope_missing', $forbidden['json']['code']);
// zamítnutý souhlas → access_denied v přesměrování
$denied = $oauth->authorizationCode($ctx, $client->clientId, 'https://app.example.com/cb', 'invoices:read', approve: false);
Assert::contains('error=access_denied', (string) $denied['location']);
// bez PKCE odmítnuto
Assert::exception(fn() => $s->get(App\Infrastructure\OAuth\AuthorizationFlow::class)->validate(
	new Nyholm\Psr7\ServerRequest('GET', '/oauth/authorize')->withQueryParams(['response_type' => 'code', 'client_id' => $client->clientId, 'redirect_uri' => 'https://app.example.com/cb']),
	$ctx->userId,
), OAuthServerException::class);

// CIMD: mimo allowlist invalid_client, po povolení zdroje projde
$cimdId = 'https://mcp.example.org/client.json';
$fetcher = $s->get(FakeCimdFetcher::class);
$fetcher->documents[$cimdId] = [
	'client_id' => $cimdId, 'client_name' => 'Example MCP', 'redirect_uris' => ['https://mcp.example.org/callback'],
	'grant_types' => ['authorization_code', 'refresh_token'], 'token_endpoint_auth_method' => 'none',
	'scope' => 'invoices:read invoices:write payments:write',
];
$e = Assert::exception(fn() => $oauth->authorizationCode($ctx, $cimdId, 'https://mcp.example.org/callback', 'invoices:read invoices:write'), OAuthServerException::class);
Assert::same('invalid_client', $e->getErrorType());
// host mimo povolené zdroje uživatele ani nepřihlášený požadavek nic nestahují (žádné SSRF, žádný záznam klienta)
Assert::same(0, $fetcher->fetches);
$admin->addSource($ctx, '*.example.org');
$anonymous = Assert::exception(fn() => $s->get(App\Infrastructure\OAuth\AuthorizationFlow::class)->validate(
	new Nyholm\Psr7\ServerRequest('GET', '/oauth/authorize')->withQueryParams([
		'response_type' => 'code', 'client_id' => $cimdId, 'redirect_uri' => 'https://mcp.example.org/callback',
		'code_challenge' => str_repeat('x', 43), 'code_challenge_method' => 'S256',
	]),
	null,
), OAuthServerException::class);
Assert::same('invalid_client', $anonymous->getErrorType());
Assert::same(0, $fetcher->fetches);
$r = $oauth->authorizationCode($ctx, $cimdId, 'https://mcp.example.org/callback', 'invoices:read invoices:write');
Assert::same(200, $r['status'], json_encode($r['json']));
$cimdToken = (string) $r['json']['access_token'];
$refresh = (string) $r['json']['refresh_token'];
$issued = $http->rest('POST', "/companies/$company/invoices/{$draft->id}/issue", $cimdToken, []);
Assert::same(200, $issued['status'], $issued['body']);
Assert::same('2611000001', $issued['json']['number']);
// CIMD dokument je v cache (24 h)
Assert::same(1, $fetcher->fetches);
Assert::same(['cimd'], array_values(array_unique(array_map(fn($c) => $c->kind, array_filter($admin->listClients($ctx), fn($c) => $c->clientId === $cimdId)))));
// cizí redirect_uri odmítnuto
Assert::exception(fn() => $oauth->authorizationCode($ctx, $cimdId, 'https://evil.example.net/cb', 'invoices:read'), OAuthServerException::class);

// refresh token: rotace (starý přestane platit)
$r1 = $http->oauth('token', ['grant_type' => 'refresh_token', 'refresh_token' => $refresh, 'client_id' => $cimdId]);
Assert::same(200, $r1['status'], $r1['body']);
$rotatedAccess = (string) $r1['json']['access_token'];
$rotatedRefresh = (string) $r1['json']['refresh_token'];
Assert::same(200, $http->rest('GET', '/companies', $rotatedAccess)['status']);
// opakované použití vyměněného refresh tokenu (krádež) zneplatní celou rodinu: i nový access a refresh token
Assert::true($http->oauth('token', ['grant_type' => 'refresh_token', 'refresh_token' => $refresh, 'client_id' => $cimdId])['status'] >= 400);
Assert::same(401, $http->rest('GET', '/companies', $rotatedAccess)['status']);
Assert::true($http->oauth('token', ['grant_type' => 'refresh_token', 'refresh_token' => $rotatedRefresh, 'client_id' => $cimdId])['status'] >= 400);
// nová autorizace (souhlas trvá) vydá platné tokeny
$r1 = $oauth->authorizationCode($ctx, $cimdId, 'https://mcp.example.org/callback', 'invoices:read invoices:write');
Assert::same(200, $r1['status'], json_encode($r1['json']));
$newAccess = (string) $r1['json']['access_token'];
$newRefresh = (string) $r1['json']['refresh_token'];

// přidělená oprávnění: odvolání zneplatní access i refresh token
$grants = $admin->listGrants($ctx);
$grant = array_values(array_filter($grants, fn($g) => $g->clientId === $cimdId))[0];
Assert::same('Example MCP', $grant->clientName);
Assert::same('mcp.example.org', $grant->sourceHost);
Assert::same(200, $http->rest('GET', '/companies', $newAccess)['status']);
$admin->revokeGrant($ctx, $grant->id);
Assert::same(401, $http->rest('GET', '/companies', $newAccess)['status']);
Assert::same(401, $http->rest('GET', '/companies', $cimdToken)['status']);
Assert::true($http->oauth('token', ['grant_type' => 'refresh_token', 'refresh_token' => $newRefresh, 'client_id' => $cimdId])['status'] >= 400);

// client_credentials + revoke (RFC 7009)
$cc = $oauth->clientCredentialsToken($ctx, ['contacts:read']);
Assert::same(200, $http->rest('GET', '/contacts', $cc)['status']);
Assert::same(403, $http->rest('GET', "/companies/$company/invoices", $cc)['status']);
$clientId = (string) json_decode((string) base64_decode(strtr(explode('.', $cc)[1], '-_', '+/')), true)['aud'];
// důvěrný klient se při revoke musí autentizovat – samotné client_id nestačí (RFC 7009 §2.1)
Assert::same(401, $http->oauth('revoke', ['token' => $cc, 'client_id' => $clientId])['status']);
Assert::same(401, $http->oauth('revoke', ['token' => $cc, 'client_id' => $clientId, 'client_secret' => 'spatne'])['status']);
Assert::same(200, $http->rest('GET', '/contacts', $cc)['status']);
$script = $admin->saveClient($ctx, null, ['name' => 'Skript revoke', 'confidential' => true, 'scopes' => ['contacts:read']]);
$scriptToken = (string) $http->oauth('token', ['grant_type' => 'client_credentials', 'client_id' => $script['client']->clientId, 'client_secret' => (string) $script['secret']])['json']['access_token'];
Assert::same(200, $http->oauth('revoke', ['token' => $scriptToken], ['Authorization' => 'Basic ' . base64_encode($script['client']->clientId . ':' . $script['secret'])])['status']);
Assert::same(401, $http->rest('GET', '/contacts', $scriptToken)['status']);
// nový secret i deaktivace klienta zneplatní už vydané tokeny (dřív platily až hodinu)
Assert::same(200, $http->rest('GET', '/contacts', $cc)['status']);
$ccClient = array_values(array_filter($admin->listClients($ctx), fn($c) => $c->clientId === $clientId))[0];
$admin->regenerateSecret($ctx, $ccClient->id);
Assert::same(401, $http->rest('GET', '/contacts', $cc)['status']);

// token jiného účtu nevidí cizí firmu (404)
$other = $s->newTenant();
$otherToken = $oauth->clientCredentialsToken($other);
Assert::same(404, $http->rest('GET', "/companies/$company/invoices", $otherToken)['status']);

// bez tokenu 401 s odkazem na metadata chráněného zdroje
$anon = $http->rest('GET', '/companies', null);
Assert::same(401, $anon['status']);
Assert::contains('resource_metadata=', $anon['headers']['www-authenticate']);
