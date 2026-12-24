<?php

declare(strict_types=1);

namespace App\Tests\Toolkit;

use App\Application\OAuth\OAuthAdministration;
use App\Application\Shared\TenantContext;
use App\Infrastructure\OAuth\AuthorizationFlow;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;


/** OAuth v testech: client_credentials a Authorization Code + PKCE (souhlas přes AuthorizationFlow). */
final class OAuthHelper
{
	public function __construct(
		private readonly Scenario $s,
		private readonly HttpCall $http,
	) {
	}


	/** @param list<string>|null $scopes */
	public function clientCredentialsToken(TenantContext $ctx, ?array $scopes = null): string
	{
		$client = $this->s->get(OAuthAdministration::class)->saveClient($ctx, null, [
			'name' => 'Skript', 'confidential' => true, 'scopes' => $scopes ?? OAuthAdministration::Scopes,
		]);
		$r = $this->http->oauth('token', [
			'grant_type' => 'client_credentials',
			'client_id' => $client['client']->clientId,
			'client_secret' => (string) $client['secret'],
		]);
		\Tester\Assert::same(200, $r['status'], $r['body']);
		return (string) $r['json']['access_token'];
	}


	/**
	 * Celý tok authorization_code + PKCE: autorizační požadavek, souhlas uživatele, výměna kódu za token.
	 * @return array{status: int, json: mixed, location: ?string}
	 */
	public function authorizationCode(TenantContext $ctx, string $clientId, string $redirectUri, string $scope, bool $approve = true): array
	{
		$verifier = bin2hex(random_bytes(32));
		$challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
		$request = new ServerRequest('GET', 'http://localhost/oauth/authorize?' . http_build_query($query = [
			'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => $redirectUri, 'scope' => $scope,
			'state' => 'xyz', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256',
		]));
		$flow = $this->s->get(AuthorizationFlow::class);
		$authRequest = $flow->validate($request->withQueryParams($query), $ctx->userId);
		$response = $flow->complete($authRequest, (int) $ctx->userId, $ctx->accountId, $approve, new Psr17Factory()->createResponse());
		$location = $response->getHeaderLine('Location');
		parse_str((string) parse_url($location, PHP_URL_QUERY), $params);
		if (!isset($params['code'])) {
			return ['status' => $response->getStatusCode(), 'json' => $params, 'location' => $location];
		}
		$r = $this->http->oauth('token', [
			'grant_type' => 'authorization_code', 'client_id' => $clientId, 'redirect_uri' => $redirectUri,
			'code' => (string) $params['code'], 'code_verifier' => $verifier,
		]);
		return ['status' => $r['status'], 'json' => $r['json'], 'location' => $location];
	}
}
