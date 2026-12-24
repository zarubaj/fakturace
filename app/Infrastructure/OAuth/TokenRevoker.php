<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth;

use App\Infrastructure\OAuth\Entity\OAuthAccessToken;
use App\Infrastructure\OAuth\Entity\OAuthRefreshToken;
use Doctrine\ORM\EntityManagerInterface;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Token\Parser;
use Lcobucci\JWT\UnencryptedToken;
use League\OAuth2\Server\CryptTrait;


/** /oauth/revoke (RFC 7009): access token (JWT → jti) i refresh token (zašifrovaný payload); vždy 200. */
final class TokenRevoker
{
	use CryptTrait;


	public function __construct(
		private readonly OAuthServerFactory $factory,
		private readonly EntityManagerInterface $em,
	) {
		$this->setEncryptionKey($factory->encryptionKey());
	}


	public function revoke(string $token, string $clientId): void
	{
		$accessId = $this->accessTokenId($token);
		if ($accessId !== null) {
			$access = $this->em->find(OAuthAccessToken::class, $accessId);
			if ($access !== null && $this->ownedBy($accessId, $clientId)) {
				$access->revoke();
				$this->em->getConnection()->executeStatement('UPDATE oauth_refresh_token SET revoked = 1 WHERE access_token_identifier = ?', [$accessId]);
			}
		} else {
			try {
				$payload = json_decode($this->decrypt($token), true, flags: JSON_THROW_ON_ERROR);
			} catch (\Throwable) {
				return;
			}
			if (is_array($payload) && ($payload['client_id'] ?? null) === $clientId && is_string($payload['refresh_token_id'] ?? null)) {
				$this->em->find(OAuthRefreshToken::class, $payload['refresh_token_id'])?->revoke();
				if (is_string($payload['access_token_id'] ?? null)) {
					$this->em->find(OAuthAccessToken::class, $payload['access_token_id'])?->revoke();
				}
			}
		}
		$this->em->flush();
	}


	private function accessTokenId(string $token): ?string
	{
		if ($token === '' || substr_count($token, '.') !== 2) {
			return null;
		}
		try {
			$jwt = new Parser(new JoseEncoder)->parse($token);
		} catch (\Throwable) {
			return null;
		}
		return $jwt instanceof UnencryptedToken ? $jwt->claims()->get('jti') : null;
	}


	private function ownedBy(string $accessId, string $clientId): bool
	{
		return $this->em->getConnection()->fetchOne('SELECT client_identifier FROM oauth_access_token WHERE identifier = ?', [$accessId]) === $clientId;
	}
}
