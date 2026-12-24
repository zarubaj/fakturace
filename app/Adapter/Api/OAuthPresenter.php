<?php

declare(strict_types=1);

namespace App\Adapter\Api;

use App\Adapter\Http\PsrBridge;
use App\Adapter\Http\PsrResponse;
use App\Application\OAuth\OAuthAdministration;
use App\Infrastructure\OAuth\OAuthServerFactory;
use App\Infrastructure\OAuth\OAuthStorage;
use App\Infrastructure\OAuth\TokenRevoker;
use League\OAuth2\Server\Exception\OAuthServerException;
use Nette\Application\IPresenter;
use Nette\Application\Request;
use Nette\Application\Response;
use Nette\Http\IRequest;


/**
 * OAuth endpointy bez UI: /oauth/token, /oauth/revoke (RFC 7009) a metadata pro objevení autorizačního serveru
 * (RFC 8414) a chráněného zdroje (RFC 9728). Dynamická registrace (RFC 7591) vypnutá – nahrazuje ji CIMD.
 */
final class OAuthPresenter implements IPresenter
{
	public function __construct(
		private readonly IRequest $httpRequest,
		private readonly PsrBridge $psr,
		private readonly OAuthServerFactory $servers,
		private readonly TokenRevoker $revoker,
		private readonly OAuthStorage $clients,
	) {
	}


	public function run(Request $request): Response
	{
		if (PsrBridge::bodyTooLarge($this->httpRequest)) {
			return new PsrResponse($this->psr->json(['error' => 'invalid_request', 'error_description' => 'Request body too large'], 413));
		}
		return new PsrResponse(match ($request->getParameter('action')) {
			'token' => $this->token(),
			'revoke' => $this->revoke(),
			'metadata' => $this->psr->json(self::authorizationServerMetadata($this->issuer())),
			'resourceMetadata' => $this->psr->json(self::protectedResourceMetadata($this->issuer(), (string) $request->getParameter('path'))),
			default => $this->psr->json(['error' => 'not_found'], 404),
		});
	}


	private function token(): \Psr\Http\Message\ResponseInterface
	{
		if ($this->httpRequest->getMethod() !== 'POST') {
			return $this->psr->json(['error' => 'invalid_request', 'error_description' => 'POST required'], 405);
		}
		try {
			return $this->servers->authorizationServer()->respondToAccessTokenRequest($this->psr->toPsr($this->httpRequest), $this->psr->response())
				->withHeader('Cache-Control', 'no-store');
		} catch (OAuthServerException $e) {
			return $e->generateHttpResponse($this->psr->response());
		}
	}


	/** RFC 7009: důvěrný klient se musí autentizovat (secret v Basic hlavičce nebo client_secret), veřejný jen client_id */
	private function revoke(): \Psr\Http\Message\ResponseInterface
	{
		if ($this->httpRequest->getMethod() !== 'POST') {
			return $this->psr->json(['error' => 'invalid_request', 'error_description' => 'POST required'], 405);
		}
		$post = $this->psr->toPsr($this->httpRequest)->getParsedBody();
		$post = is_array($post) ? $post : [];
		$clientId = is_string($post['client_id'] ?? null) ? $post['client_id'] : '';
		$secret = is_string($post['client_secret'] ?? null) ? $post['client_secret'] : null;
		$auth = (string) $this->httpRequest->getHeader('Authorization');
		if (str_starts_with($auth, 'Basic ')) {
			$pair = explode(':', (string) base64_decode(substr($auth, 6)), 2);
			$clientId = rawurldecode($pair[0]);
			$secret = isset($pair[1]) ? rawurldecode($pair[1]) : null;
		}
		if ($clientId === '' || !$this->clients->validateClient($clientId, $secret, null)) {
			return $this->psr->json(['error' => 'invalid_client'], 401)->withHeader('WWW-Authenticate', 'Basic realm="oauth"');
		}
		if (is_string($post['token'] ?? null)) {
			$this->revoker->revoke($post['token'], $clientId);
		}
		return $this->psr->response()->withStatus(200);
	}


	private function issuer(): string
	{
		return rtrim($this->httpRequest->getUrl()->getBaseUrl(), '/');
	}


	/** @return array<string, mixed> RFC 8414 */
	public static function authorizationServerMetadata(string $issuer): array
	{
		return [
			'issuer' => $issuer,
			'authorization_endpoint' => $issuer . '/oauth/authorize',
			'token_endpoint' => $issuer . '/oauth/token',
			'revocation_endpoint' => $issuer . '/oauth/revoke',
			'response_types_supported' => ['code'],
			'grant_types_supported' => ['authorization_code', 'refresh_token', 'client_credentials'],
			'code_challenge_methods_supported' => ['S256'],
			'token_endpoint_auth_methods_supported' => ['none', 'client_secret_basic', 'client_secret_post'],
			'revocation_endpoint_auth_methods_supported' => ['none', 'client_secret_basic', 'client_secret_post'],
			'scopes_supported' => OAuthAdministration::Scopes,
			'client_id_metadata_document_supported' => true,
		];
	}


	/** @return array<string, mixed> RFC 9728; resource podle cesty za .well-known (/mcp nebo /api/v1) */
	public static function protectedResourceMetadata(string $issuer, string $path): array
	{
		$path = '/' . trim($path, '/');
		return [
			'resource' => $issuer . ($path === '/' ? '/mcp' : $path),
			'authorization_servers' => [$issuer],
			'scopes_supported' => OAuthAdministration::Scopes,
			'bearer_methods_supported' => ['header'],
			'resource_name' => 'Fakturace',
		];
	}
}
