<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth;

use App\Infrastructure\OAuth\Entity\ClientKind;
use App\Infrastructure\OAuth\Entity\OAuthConsent;
use App\Infrastructure\OAuth\League\ClientEntity;
use App\Infrastructure\OAuth\League\UserEntity;
use App\Model\Account\AccountRepository;
use App\Model\Shared\Clock;
use Doctrine\ORM\EntityManagerInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\RequestTypes\AuthorizationRequestInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;


/**
 * /oauth/authorize: ověření požadavku (CIMD klient se stáhne), povinné PKCE S256, výběr účtu podle
 * vlastnictví klienta / allowlistu zdrojů CIMD, uložení souhlasu a přesměrování s kódem.
 */
final class AuthorizationFlow
{
	public function __construct(
		private readonly OAuthServerFactory $factory,
		private readonly OAuthStorage $storage,
		private readonly CimdResolver $cimd,
		private readonly AccountRepository $accounts,
		private readonly EntityManagerInterface $em,
		private readonly Clock $clock,
	) {
	}


	/**
	 * CIMD klient se stáhne jen pro přihlášeného uživatele ($userId) a jen z hostu, který je povolený zdroj
	 * v některém z jeho účtů – nepřihlášený ani cizí host nevyvolá žádný odchozí požadavek ani záznam klienta.
	 * @throws OAuthServerException
	 */
	public function validate(ServerRequestInterface $request, ?int $userId): AuthorizationRequestInterface
	{
		$params = $request->getQueryParams();
		$clientId = is_string($params['client_id'] ?? null) ? $params['client_id'] : '';
		if (CimdResolver::isCimdClientId($clientId)) {
			if ($userId === null || !$this->isSourceAllowedForUser($userId, (string) parse_url($clientId, PHP_URL_HOST))) {
				throw OAuthServerException::invalidClient($request);
			}
			try {
				$this->cimd->resolve($clientId);
			} catch (CimdException $e) {
				throw OAuthServerException::invalidClient($request);
			}
		}
		// OAuth 2.1: PKCE (S256) povinné pro všechny klienty
		if (($params['code_challenge'] ?? '') === '' || ($params['code_challenge_method'] ?? '') !== 'S256') {
			throw OAuthServerException::invalidRequest('code_challenge', 'PKCE (code_challenge_method=S256) je povinné.');
		}
		return $this->factory->authorizationServer()->validateAuthorizationRequest($request);
	}


	/**
	 * Účty uživatele, ve kterých smí klient získat přístup: registrovaný jen ve svém účtu,
	 * CIMD tam, kde host odpovídá povolenému zdroji.
	 * @return list<array{id: int, name: string}>
	 */
	public function eligibleAccounts(AuthorizationRequestInterface $authRequest, int $userId): array
	{
		$client = $authRequest->getClient();
		\assert($client instanceof ClientEntity);
		$host = (string) parse_url($client->getIdentifier(), PHP_URL_HOST);
		$result = [];
		foreach ($this->accounts->accountsOfUser($userId) as $account) {
			$ok = $client->cimd ? $this->storage->isSourceAllowed($account->getId(), $host) : $client->accountId === $account->getId();
			if ($ok) {
				$result[] = ['id' => $account->getId(), 'name' => $account->getName()];
			}
		}
		return $result;
	}


	private function isSourceAllowedForUser(int $userId, string $host): bool
	{
		foreach ($this->accounts->accountsOfUser($userId) as $account) {
			if ($this->storage->isSourceAllowed($account->getId(), $host)) {
				return true;
			}
		}
		return false;
	}


	/** @return array{name: string, host: ?string, kind: string, scopes: list<string>} údaje pro souhlasovou obrazovku */
	public function describe(AuthorizationRequestInterface $authRequest): array
	{
		$client = $authRequest->getClient();
		\assert($client instanceof ClientEntity);
		return [
			'name' => $client->getName(),
			'host' => $client->cimd ? (string) parse_url($client->getIdentifier(), PHP_URL_HOST) : null,
			'kind' => $client->cimd ? ClientKind::Cimd->value : ClientKind::Registered->value,
			'scopes' => array_values(array_map(static fn(ScopeEntityInterface $s): string => $s->getIdentifier(), $authRequest->getScopes())),
		];
	}


	/** @throws OAuthServerException */
	public function complete(AuthorizationRequestInterface $authRequest, int $userId, ?int $accountId, bool $approved, ResponseInterface $response): ResponseInterface
	{
		if ($approved) {
			$eligible = array_column($this->eligibleAccounts($authRequest, $userId), 'id');
			if ($accountId === null || !in_array($accountId, $eligible, true)) {
				throw OAuthServerException::invalidClient($this->dummyRequest());
			}
			$scopes = $this->describe($authRequest)['scopes'];
			$clientId = $authRequest->getClient()->getIdentifier();
			$consent = $this->storage->activeConsent($userId, $accountId, $clientId);
			if ($consent === null) {
				$this->em->persist(new OAuthConsent($userId, $accountId, $clientId, $scopes, $this->clock->now()));
			} else {
				$consent->regrant($scopes, $this->clock->now());
			}
			$this->em->flush();
		}
		// league vyžaduje uživatele i při zamítnutí
		$authRequest->setUser(new UserEntity($userId, $accountId ?? 0));
		$authRequest->setAuthorizationApproved($approved);
		try {
			return $this->factory->authorizationServer()->completeAuthorizationRequest($authRequest, $response);
		} catch (OAuthServerException $e) {
			// zamítnutí: přesměrování zpět k aplikaci s error=access_denied
			if ($e->hasRedirect()) {
				return $e->generateHttpResponse($response);
			}
			throw $e;
		}
	}


	private function dummyRequest(): ServerRequestInterface
	{
		return new \Nyholm\Psr7\ServerRequest('GET', '/oauth/authorize');
	}
}
