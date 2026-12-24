<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth;

use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\CryptKey;
use League\OAuth2\Server\Grant\AuthCodeGrant;
use League\OAuth2\Server\Grant\ClientCredentialsGrant;
use League\OAuth2\Server\Grant\RefreshTokenGrant;
use League\OAuth2\Server\ResourceServer;
use Nette\Utils\FileSystem;


/**
 * OAuth 2.1: authorization_code + PKCE, refresh_token (rotace), client_credentials; implicit a password grant
 * se nepovolují. Access token JWT RS256 na 1 h, refresh token 30 dní, autorizační kód 10 min.
 * Klíče v config/keys (mimo git): oauth-private.key, oauth-public.key, oauth-encryption.key (make keys).
 */
final class OAuthServerFactory
{
	public const string AccessTokenTtl = 'PT1H';
	public const string RefreshTokenTtl = 'P30D';


	public function __construct(
		private readonly OAuthStorage $storage,
		private readonly string $keysDir,
	) {
	}


	public function authorizationServer(): AuthorizationServer
	{
		$server = new AuthorizationServer(
			$this->storage,
			$this->storage,
			$this->storage,
			new CryptKey($this->keysDir . '/oauth-private.key', null, false),
			$this->encryptionKey(),
		);
		$accessTtl = new \DateInterval(self::AccessTokenTtl);

		$authCode = new AuthCodeGrant($this->storage, $this->storage, new \DateInterval('PT10M'));
		$authCode->setRefreshTokenTTL(new \DateInterval(self::RefreshTokenTtl));
		$server->enableGrantType($authCode, $accessTtl);

		$refresh = new RefreshTokenGrant($this->storage);
		$refresh->setRefreshTokenTTL(new \DateInterval(self::RefreshTokenTtl));
		$server->enableGrantType($refresh, $accessTtl);

		$server->enableGrantType(new ClientCredentialsGrant, $accessTtl);
		$server->revokeRefreshTokens(true);
		return $server;
	}


	public function resourceServer(): ResourceServer
	{
		return new ResourceServer($this->storage, new CryptKey($this->keysDir . '/oauth-public.key', null, false));
	}


	public function encryptionKey(): string
	{
		return trim(FileSystem::read($this->keysDir . '/oauth-encryption.key'));
	}


	public function publicKeyPath(): string
	{
		return $this->keysDir . '/oauth-public.key';
	}


	/** vygeneruje chybějící klíče (oauth:keys) */
	public function generateKeys(bool $force = false): bool
	{
		FileSystem::createDir($this->keysDir, 0o700);
		$private = $this->keysDir . '/oauth-private.key';
		if (is_file($private) && !$force) {
			return false;
		}
		$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
		if ($key === false) {
			throw new \RuntimeException('Nepodařilo se vygenerovat RSA klíč.');
		}
		openssl_pkey_export($key, $pem);
		$details = openssl_pkey_get_details($key);
		FileSystem::write($private, (string) $pem, 0o600);
		FileSystem::write($this->keysDir . '/oauth-public.key', (string) ($details['key'] ?? ''), 0o600);
		FileSystem::write($this->keysDir . '/oauth-encryption.key', base64_encode(random_bytes(32)), 0o600);
		return true;
	}
}
