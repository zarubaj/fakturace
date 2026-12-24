<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth;

use App\Infrastructure\OAuth\Entity\ClientKind;
use App\Infrastructure\OAuth\Entity\OAuthAccessToken;
use App\Infrastructure\OAuth\Entity\OAuthAuthCode;
use App\Infrastructure\OAuth\Entity\OAuthClient;
use App\Infrastructure\OAuth\Entity\OAuthClientSource;
use App\Infrastructure\OAuth\Entity\OAuthConsent;
use App\Infrastructure\OAuth\Entity\OAuthRefreshToken;
use App\Infrastructure\OAuth\Entity\OAuthScope;
use App\Infrastructure\OAuth\League\AccessTokenEntity;
use App\Infrastructure\OAuth\League\AuthCodeEntity;
use App\Infrastructure\OAuth\League\ClientEntity;
use App\Infrastructure\OAuth\League\RefreshTokenEntity;
use App\Infrastructure\OAuth\League\ScopeEntity;
use App\Infrastructure\OAuth\League\UserEntity;
use App\Model\Shared\Clock;
use Doctrine\ORM\EntityManagerInterface;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\AuthCodeEntityInterface;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\RefreshTokenEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Repositories\AccessTokenRepositoryInterface;
use League\OAuth2\Server\Repositories\AuthCodeRepositoryInterface;
use League\OAuth2\Server\Repositories\ClientRepositoryInterface;
use League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;
use League\OAuth2\Server\Repositories\ScopeRepositoryInterface;


/**
 * Úložiště league/oauth2-server nad Doctrine. Implicit a password grant se nepovolují (AuthorizationServerFactory);
 * CIMD klienti jsou vždy veřejní. Každý zápis se hned uloží (token endpoint nemá jinou transakční hranici).
 */
final class OAuthStorage implements \App\Application\Account\UserTokenRevocation, ClientRepositoryInterface, AccessTokenRepositoryInterface, RefreshTokenRepositoryInterface, AuthCodeRepositoryInterface, ScopeRepositoryInterface
{
	public function __construct(
		private readonly EntityManagerInterface $em,
		private readonly Clock $clock,
	) {
	}


	public function findClient(string $identifier): ?OAuthClient
	{
		return $this->em->getRepository(OAuthClient::class)->findOneBy(['identifier' => $identifier]);
	}


	public static function toLeague(OAuthClient $client): ClientEntity
	{
		return new ClientEntity(
			$client->getIdentifier(),
			$client->getName(),
			$client->getRedirectUris(),
			$client->isConfidential(),
			$client->getAccountId(),
			$client->getScopes(),
			$client->getKind() === ClientKind::Cimd,
		);
	}


	// ---------------------------------------------------------------- klienti

	public function getClientEntity(string $clientIdentifier): ?ClientEntityInterface
	{
		$client = $this->findClient($clientIdentifier);
		return $client !== null && $client->isActive() ? self::toLeague($client) : null;
	}


	public function validateClient(string $clientIdentifier, ?string $clientSecret, ?string $grantType): bool
	{
		$client = $this->findClient($clientIdentifier);
		if ($client === null || !$client->isActive()) {
			return false;
		}
		// client_credentials jen pro důvěrné registrované klienty (vlastní skripty účtu)
		if ($grantType === 'client_credentials' && (!$client->isConfidential() || $client->getAccountId() === null)) {
			return false;
		}
		if (!$client->isConfidential()) {
			return true;
		}
		$hash = $client->getSecretHash();
		return $clientSecret !== null && $hash !== null && password_verify($clientSecret, $hash);
	}


	// ---------------------------------------------------------------- access token

	public function getNewToken(ClientEntityInterface $clientEntity, array $scopes, ?string $userIdentifier = null): AccessTokenEntityInterface
	{
		$token = new AccessTokenEntity;
		$token->setClient($clientEntity);
		foreach ($scopes as $scope) {
			$token->addScope($scope);
		}
		if ($userIdentifier === null && $clientEntity instanceof ClientEntity && $clientEntity->accountId !== null) {
			$userIdentifier = 'client:' . $clientEntity->accountId;
		}
		if ($userIdentifier !== null && $userIdentifier !== '') {
			$token->setUserIdentifier($userIdentifier);
		}
		return $token;
	}


	public function persistNewAccessToken(AccessTokenEntityInterface $accessTokenEntity): void
	{
		$subject = UserEntity::parse((string) $accessTokenEntity->getUserIdentifier()) ?? throw new \LogicException('Token bez účtu.');
		$this->em->persist(new OAuthAccessToken(
			$accessTokenEntity->getIdentifier(),
			$accessTokenEntity->getClient()->getIdentifier(),
			$subject['userId'],
			$subject['accountId'],
			array_values(array_map(static fn(ScopeEntityInterface $s): string => $s->getIdentifier(), $accessTokenEntity->getScopes())),
			$accessTokenEntity->getExpiryDateTime(),
			$this->clock->now(),
		));
		$this->em->flush();
	}


	public function revokeAccessToken(string $tokenId): void
	{
		$this->em->find(OAuthAccessToken::class, $tokenId)?->revoke();
		$this->em->flush();
	}


	public function isAccessTokenRevoked(string $tokenId): bool
	{
		// přímo z DB, ne z identity map: zneplatnění jinde (DBAL UPDATE, souběžný požadavek) se projeví hned
		$revoked = $this->em->getConnection()->fetchOne('SELECT revoked FROM oauth_access_token WHERE identifier = ?', [$tokenId]);
		return $revoked === false || (bool) $revoked;
	}


	// ---------------------------------------------------------------- refresh token

	public function getNewRefreshToken(): RefreshTokenEntityInterface
	{
		return new RefreshTokenEntity;
	}


	public function persistNewRefreshToken(RefreshTokenEntityInterface $refreshTokenEntity): void
	{
		$this->em->persist(new OAuthRefreshToken(
			$refreshTokenEntity->getIdentifier(),
			$refreshTokenEntity->getAccessToken()->getIdentifier(),
			$refreshTokenEntity->getExpiryDateTime(),
			$this->clock->now(),
		));
		$this->em->flush();
	}


	/**
	 * Rotace refresh tokenu: zneplatnění atomicky (WHERE revoked = 0) – ze dvou souběžných výměn téhož tokenu
	 * projde jen jedna, druhá dostane invalid_grant (league kontroluje a revokuje zvlášť).
	 * @throws OAuthServerException
	 */
	public function revokeRefreshToken(string $tokenId): void
	{
		$changed = $this->em->getConnection()->executeStatement('UPDATE oauth_refresh_token SET revoked = 1 WHERE identifier = ? AND revoked = 0', [$tokenId]);
		if ($changed === 0) {
			throw OAuthServerException::invalidRefreshToken('Refresh token už byl použit.');
		}
	}


	public function isRefreshTokenRevoked(string $tokenId): bool
	{
		$revoked = $this->em->getConnection()->fetchOne('SELECT revoked FROM oauth_refresh_token WHERE identifier = ?', [$tokenId]);
		if ($revoked === false) {
			return true;
		}
		if ((bool) $revoked) {
			// opakované použití vyměněného tokenu = pravděpodobně ukradený (OAuth 2.1 / BCP): zneplatnit celou rodinu
			// tokenů uživatele a klienta, ať útočník ani oběť nepokračují s uniklou větví
			$this->revokeFamily($tokenId);
			return true;
		}
		// odvolaný souhlas zneplatní i refresh token (přes jeho access token)
		$access = $this->em->getConnection()->fetchAssociative(
			'SELECT client_identifier, user_id, account_id, revoked FROM oauth_access_token WHERE identifier = (SELECT access_token_identifier FROM oauth_refresh_token WHERE identifier = ?)',
			[$tokenId],
		);
		return $access === false || ($access['user_id'] !== null && !$this->hasActiveConsent((int) $access['user_id'], (int) $access['account_id'], (string) $access['client_identifier']));
	}


	// ---------------------------------------------------------------- autorizační kód

	public function getNewAuthCode(): AuthCodeEntityInterface
	{
		return new AuthCodeEntity;
	}


	public function persistNewAuthCode(AuthCodeEntityInterface $authCodeEntity): void
	{
		$this->em->persist(new OAuthAuthCode(
			$authCodeEntity->getIdentifier(),
			$authCodeEntity->getClient()->getIdentifier(),
			(string) $authCodeEntity->getUserIdentifier(),
			$authCodeEntity->getExpiryDateTime(),
			$this->clock->now(),
		));
		$this->em->flush();
	}


	public function revokeAuthCode(string $codeId): void
	{
		$this->em->find(OAuthAuthCode::class, $codeId)?->revoke();
		$this->em->flush();
	}


	public function isAuthCodeRevoked(string $codeId): bool
	{
		return $this->em->find(OAuthAuthCode::class, $codeId)?->isRevoked() ?? true;
	}


	// ---------------------------------------------------------------- scopes

	public function getScopeEntityByIdentifier(string $identifier): ?ScopeEntityInterface
	{
		return $this->em->find(OAuthScope::class, $identifier) !== null ? new ScopeEntity($identifier) : null;
	}


	/** Výsledné scopes = požadované ∩ povolené klientovi (u autorizačního kódu i ∩ udělený souhlas). */
	public function finalizeScopes(array $scopes, string $grantType, ClientEntityInterface $clientEntity, ?string $userIdentifier = null, ?string $authCodeId = null): array
	{
		$allowed = $clientEntity instanceof ClientEntity ? $clientEntity->scopes : [];
		if ($scopes === []) {
			$scopes = array_map(static fn(string $s) => new ScopeEntity($s), $allowed);
		}
		$subject = $userIdentifier !== null ? UserEntity::parse($userIdentifier) : null;
		$consented = null;
		if ($subject !== null && $subject['userId'] !== null) {
			$consent = $this->activeConsent($subject['userId'], $subject['accountId'], $clientEntity->getIdentifier());
			$consented = $consent?->getScopes() ?? [];
		}
		return array_values(array_filter($scopes, static fn(ScopeEntityInterface $s): bool => in_array($s->getIdentifier(), $allowed, true)
			&& ($consented === null || in_array($s->getIdentifier(), $consented, true))));
	}


	// ---------------------------------------------------------------- souhlasy a allowlist

	public function activeConsent(int $userId, int $accountId, string $clientIdentifier): ?OAuthConsent
	{
		return $this->em->getRepository(OAuthConsent::class)->findOneBy(
			['userId' => $userId, 'accountId' => $accountId, 'clientIdentifier' => $clientIdentifier, 'revokedAt' => null],
			['id' => 'DESC'],
		);
	}


	public function hasActiveConsent(int $userId, int $accountId, string $clientIdentifier): bool
	{
		return $this->activeConsent($userId, $accountId, $clientIdentifier) !== null;
	}


	/** odpovídá host CIMD klienta některému povolenému zdroji účtu? */
	public function isSourceAllowed(int $accountId, string $host): bool
	{
		foreach ($this->em->getRepository(OAuthClientSource::class)->findBy(['accountId' => $accountId, 'enabled' => true]) as $source) {
			if ($source->matches($host)) {
				return true;
			}
		}
		return false;
	}


	/** odvolání souhlasu: access i refresh tokeny klienta pro uživatele v účtu */
	private function revokeFamily(string $refreshTokenId): void
	{
		$access = $this->em->getConnection()->fetchAssociative(
			'SELECT client_identifier, user_id, account_id FROM oauth_access_token WHERE identifier = (SELECT access_token_identifier FROM oauth_refresh_token WHERE identifier = ?)',
			[$refreshTokenId],
		);
		if ($access !== false && $access['user_id'] !== null) {
			$this->revokeTokens((int) $access['user_id'], (int) $access['account_id'], (string) $access['client_identifier']);
		}
	}


	/** všechny tokeny klienta (deaktivace, nový secret) */
	public function revokeClientTokens(string $clientIdentifier): void
	{
		$conn = $this->em->getConnection();
		$conn->executeStatement(
			'UPDATE oauth_refresh_token SET revoked = 1 WHERE access_token_identifier IN (SELECT identifier FROM oauth_access_token WHERE client_identifier = ?)',
			[$clientIdentifier],
		);
		$conn->executeStatement('UPDATE oauth_access_token SET revoked = 1 WHERE client_identifier = ?', [$clientIdentifier]);
		$conn->executeStatement('UPDATE oauth_auth_code SET revoked = 1 WHERE client_identifier = ?', [$clientIdentifier]);
	}


	/** všechny tokeny a nevyzvednuté kódy uživatele napříč účty a klienty (UserTokenRevocation) */
	public function revokeAll(int $userId): void
	{
		$conn = $this->em->getConnection();
		$conn->executeStatement(
			'UPDATE oauth_refresh_token SET revoked = 1 WHERE access_token_identifier IN (SELECT identifier FROM oauth_access_token WHERE user_id = ?)',
			[$userId],
		);
		$conn->executeStatement('UPDATE oauth_access_token SET revoked = 1 WHERE user_id = ?', [$userId]);
		$conn->executeStatement('UPDATE oauth_auth_code SET revoked = 1 WHERE user_identifier = ?', [(string) $userId]);
	}


	public function revokeTokens(int $userId, int $accountId, string $clientIdentifier): void
	{
		$conn = $this->em->getConnection();
		$conn->executeStatement(
			'UPDATE oauth_refresh_token SET revoked = 1 WHERE access_token_identifier IN (SELECT identifier FROM oauth_access_token WHERE user_id = ? AND account_id = ? AND client_identifier = ?)',
			[$userId, $accountId, $clientIdentifier],
		);
		$conn->executeStatement(
			'UPDATE oauth_access_token SET revoked = 1 WHERE user_id = ? AND account_id = ? AND client_identifier = ?',
			[$userId, $accountId, $clientIdentifier],
		);
	}
}
