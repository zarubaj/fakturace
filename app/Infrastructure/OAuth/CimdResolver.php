<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth;

use App\Infrastructure\OAuth\Entity\ClientKind;
use App\Infrastructure\OAuth\Entity\OAuthClient;
use App\Infrastructure\OAuth\Entity\OAuthScope;
use App\Model\Shared\Clock;
use Doctrine\ORM\EntityManagerInterface;


/**
 * Client ID Metadata Document: client_id je HTTPS URL s JSON metadaty. Dokument se stáhne při prvním
 * autorizačním požadavku, ověří (client_id = URL, redirect_uris, token_endpoint_auth_method none) a uloží
 * do oauth_client (kind = cimd) s cache 24 h. CIMD klienti jsou vždy veřejní, PKCE povinné.
 */
final class CimdResolver
{
	private const int CacheSeconds = 86400;


	public function __construct(
		private readonly OAuthStorage $storage,
		private readonly CimdFetcher $fetcher,
		private readonly EntityManagerInterface $em,
		private readonly Clock $clock,
	) {
	}


	public static function isCimdClientId(string $clientId): bool
	{
		$parts = parse_url($clientId);
		return is_array($parts) && ($parts['scheme'] ?? '') === 'https' && ($parts['host'] ?? '') !== ''
			&& isset($parts['path']) && $parts['path'] !== '/' && !isset($parts['fragment']) && !isset($parts['user']);
	}


	/** @throws CimdException */
	public function resolve(string $clientId, bool $refresh = false): OAuthClient
	{
		if (!self::isCimdClientId($clientId)) {
			throw new CimdException('client_id není platná HTTPS URL dokumentu.');
		}
		$client = $this->storage->findClient($clientId);
		if ($client !== null && $client->getKind() !== ClientKind::Cimd) {
			throw new CimdException('client_id koliduje s registrovaným klientem.');
		}
		$fetchedAt = $client?->getMetadataFetchedAt();
		if ($client !== null && !$refresh && $fetchedAt !== null && $fetchedAt->getTimestamp() > $this->clock->now()->getTimestamp() - self::CacheSeconds) {
			return $client;
		}

		$doc = $this->fetcher->fetch($clientId);
		if (($doc['client_id'] ?? null) !== $clientId) {
			throw new CimdException('client_id v dokumentu neodpovídá jeho URL.');
		}
		$redirects = $doc['redirect_uris'] ?? null;
		if (!is_array($redirects) || $redirects === [] || array_filter($redirects, static fn($u) => !is_string($u) || !self::validRedirect($u)) !== []) {
			throw new CimdException('Dokument musí obsahovat platné redirect_uris.');
		}
		if (($doc['token_endpoint_auth_method'] ?? 'none') !== 'none') {
			throw new CimdException('CIMD klient musí být veřejný (token_endpoint_auth_method: none).');
		}
		$name = is_string($doc['client_name'] ?? null) && $doc['client_name'] !== '' ? mb_substr($doc['client_name'], 0, 255) : (string) parse_url($clientId, PHP_URL_HOST);
		$requested = is_string($doc['scope'] ?? null) ? preg_split('~\s+~', trim($doc['scope'])) ?: [] : OAuthScope::All;
		$scopes = array_values(array_intersect(OAuthScope::All, $requested));
		/** @var list<string> $redirects */
		$redirects = array_values($redirects);

		if ($client === null) {
			$client = new OAuthClient($clientId, null, $name, ClientKind::Cimd, false, $redirects, $scopes);
			$this->em->persist($client);
		}
		$client->refreshMetadata($name, $doc, $redirects, $scopes, $this->clock->now());
		$this->em->flush();
		return $client;
	}


	/** https, nebo http jen na loopback (nativní aplikace) */
	private static function validRedirect(string $uri): bool
	{
		$parts = parse_url($uri);
		if (!is_array($parts) || isset($parts['fragment'])) {
			return false;
		}
		$scheme = $parts['scheme'] ?? '';
		$host = $parts['host'] ?? '';
		return $scheme === 'https' || ($scheme === 'http' && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true));
	}
}
