<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth;

use App\Application\OAuth\ClientSourceDto;
use App\Application\OAuth\GrantDto;
use App\Application\OAuth\OAuthAdministration;
use App\Application\OAuth\OAuthClientDto;
use App\Application\Schema\InputValidator;
use App\Application\Schema\S;
use App\Application\Shared\AuditLog;
use App\Application\Shared\FieldError;
use App\Application\Shared\TenantContext;
use App\Application\Shared\ValidationFailed;
use App\Infrastructure\OAuth\Entity\ClientKind;
use App\Infrastructure\OAuth\Entity\OAuthClient;
use App\Infrastructure\OAuth\Entity\OAuthClientSource;
use App\Infrastructure\OAuth\Entity\OAuthConsent;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use Doctrine\ORM\EntityManagerInterface;
use Nette\Utils\Json;


final class DoctrineOAuthAdministration implements OAuthAdministration
{
	public function __construct(
		private readonly EntityManagerInterface $em,
		private readonly OAuthStorage $storage,
		private readonly CimdResolver $cimd,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	public function listClients(TenantContext $ctx): array
	{
		$registered = $this->em->getRepository(OAuthClient::class)->findBy(['accountId' => $ctx->accountId], ['name' => 'ASC']);
		$cimd = array_filter(
			$this->em->getRepository(OAuthClient::class)->findBy(['kind' => ClientKind::Cimd], ['name' => 'ASC']),
			fn(OAuthClient $c): bool => $this->storage->isSourceAllowed($ctx->accountId, (string) $c->getSourceHost()) || $this->hasConsentInAccount($ctx->accountId, $c),
		);
		return array_map(self::dto(...), [...$registered, ...array_values($cimd)]);
	}


	public function getClient(TenantContext $ctx, int $id): OAuthClientDto
	{
		return self::dto($this->findVisible($ctx, $id));
	}


	public function saveClient(TenantContext $ctx, ?int $id, array $input): array
	{
		$v = InputValidator::validate(S::object([
			'name' => S::string()->required(),
			'confidential' => S::bool()->default(false),
			'redirectUris' => S::listOf(S::string(1024))->max(10),
			'scopes' => S::listOf(S::enum(self::Scopes))->min(1),
			'active' => S::bool()->default(true),
		]), $input);
		/** @var list<string> $redirects */
		$redirects = array_values(array_filter((array) ($v['redirectUris'] ?? []), is_string(...)));
		$errors = [];
		foreach ($redirects as $i => $uri) {
			$scheme = parse_url($uri, PHP_URL_SCHEME);
			$host = parse_url($uri, PHP_URL_HOST);
			if (!($scheme === 'https' || ($scheme === 'http' && in_array($host, ['localhost', '127.0.0.1'], true))) || str_contains($uri, '#')) {
				$errors[] = new FieldError("redirectUris.$i", 'oauth.redirect_uri_invalid');
			}
		}
		$confidential = (bool) ($v['confidential'] ?? false);
		if (!$confidential && $redirects === []) {
			$errors[] = new FieldError('redirectUris', 'oauth.redirect_uri_required');
		}
		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}
		/** @var list<string> $scopes */
		$scopes = array_values(array_unique((array) $v['scopes']));
		$name = (string) $v['name'];
		$secret = null;
		if ($id === null) {
			$client = new OAuthClient('app_' . bin2hex(random_bytes(12)), $ctx->accountId, $name, ClientKind::Registered, $confidential, $redirects, $scopes);
			if ($confidential) {
				$secret = $this->newSecret($client);
			}
			$this->em->persist($client);
		} else {
			$client = $this->findRegistered($ctx, $id);
			$client->update($name, $confidential, $redirects, $scopes, (bool) ($v['active'] ?? true));
			if ($confidential && $client->getSecretHash() === null) {
				$secret = $this->newSecret($client);
			}
			if (!$client->isActive()) {
				$this->storage->revokeClientTokens($client->getIdentifier());
			}
		}
		$this->em->flush();
		$this->audit->record($ctx, $id === null ? 'oauth.client_created' : 'oauth.client_updated', 'oauth_client', $client->getId(), ['clientId' => $client->getIdentifier()]);
		$this->em->flush();
		return ['client' => self::dto($client), 'secret' => $secret];
	}


	public function regenerateSecret(TenantContext $ctx, int $id): string
	{
		$client = $this->findRegistered($ctx, $id);
		if (!$client->isConfidential()) {
			throw new DomainError('oauth.not_confidential');
		}
		$secret = $this->newSecret($client);
		// nový secret = reakce na únik: tokeny získané starým secretem neplatí
		$this->storage->revokeClientTokens($client->getIdentifier());
		$this->audit->record($ctx, 'oauth.secret_regenerated', 'oauth_client', $id);
		$this->em->flush();
		return $secret;
	}


	public function refreshMetadata(TenantContext $ctx, int $id): OAuthClientDto
	{
		$client = $this->findVisible($ctx, $id);
		if ($client->getKind() !== ClientKind::Cimd) {
			throw new DomainError('oauth.not_cimd');
		}
		try {
			$client = $this->cimd->resolve($client->getIdentifier(), refresh: true);
		} catch (CimdException $e) {
			throw new DomainError('oauth.cimd_fetch_failed', ['reason' => $e->getMessage()]);
		}
		return self::dto($client);
	}


	public function listSources(TenantContext $ctx): array
	{
		return array_map(
			static fn(OAuthClientSource $s) => new ClientSourceDto($s->getId(), $s->getHostPattern(), $s->isEnabled()),
			$this->em->getRepository(OAuthClientSource::class)->findBy(['accountId' => $ctx->accountId], ['hostPattern' => 'ASC']),
		);
	}


	public function addSource(TenantContext $ctx, string $hostPattern): ClientSourceDto
	{
		$pattern = strtolower(trim($hostPattern));
		if (!preg_match('~^(\*\.)?([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$~D', $pattern)) {
			throw ValidationFailed::field('hostPattern', 'oauth.host_pattern_invalid');
		}
		if ($this->em->getRepository(OAuthClientSource::class)->count(['accountId' => $ctx->accountId, 'hostPattern' => $pattern]) > 0) {
			throw ValidationFailed::field('hostPattern', 'oauth.host_pattern_exists');
		}
		$source = new OAuthClientSource($ctx->accountId, $pattern);
		$this->em->persist($source);
		$this->em->flush();
		$this->audit->record($ctx, 'oauth.source_added', 'oauth_client_source', $source->getId(), ['hostPattern' => $pattern]);
		$this->em->flush();
		return new ClientSourceDto($source->getId(), $pattern, true);
	}


	public function setSourceEnabled(TenantContext $ctx, int $id, bool $enabled): void
	{
		$this->findSource($ctx, $id)->setEnabled($enabled);
		$this->audit->record($ctx, $enabled ? 'oauth.source_enabled' : 'oauth.source_disabled', 'oauth_client_source', $id);
		$this->em->flush();
	}


	public function deleteSource(TenantContext $ctx, int $id): void
	{
		$source = $this->findSource($ctx, $id);
		$this->audit->record($ctx, 'oauth.source_deleted', 'oauth_client_source', $id, ['hostPattern' => $source->getHostPattern()]);
		$this->em->remove($source);
		$this->em->flush();
	}


	public function listGrants(TenantContext $ctx): array
	{
		$consents = $this->em->getRepository(OAuthConsent::class)->findBy(
			['userId' => (int) $ctx->userId, 'accountId' => $ctx->accountId, 'revokedAt' => null],
			['grantedAt' => 'DESC'],
		);
		return array_map(function (OAuthConsent $c): GrantDto {
			$client = $this->storage->findClient($c->getClientIdentifier());
			return new GrantDto(
				$c->getId(),
				$c->getClientIdentifier(),
				$client?->getName() ?? $c->getClientIdentifier(),
				$client?->getSourceHost(),
				$c->getScopes(),
				$c->getGrantedAt()->format(\DATE_ATOM),
				$c->getLastUsedAt()?->format(\DATE_ATOM),
			);
		}, $consents);
	}


	public function revokeGrant(TenantContext $ctx, int $grantId): void
	{
		$consent = $this->em->getRepository(OAuthConsent::class)->findOneBy(['id' => $grantId, 'userId' => (int) $ctx->userId, 'accountId' => $ctx->accountId])
			?? throw NotFound::entity('oauth_consent', $grantId);
		$consent->revoke($this->clock->now());
		$this->storage->revokeTokens($consent->getUserId(), $consent->getAccountId(), $consent->getClientIdentifier());
		$this->audit->record($ctx, 'oauth.grant_revoked', 'oauth_consent', $grantId, ['clientId' => $consent->getClientIdentifier()]);
		$this->em->flush();
	}


	private function newSecret(OAuthClient $client): string
	{
		$secret = bin2hex(random_bytes(24));
		$client->setSecretHash(password_hash($secret, PASSWORD_DEFAULT));
		return $secret;
	}


	private function findRegistered(TenantContext $ctx, int $id): OAuthClient
	{
		return $this->em->getRepository(OAuthClient::class)->findOneBy(['id' => $id, 'accountId' => $ctx->accountId, 'kind' => ClientKind::Registered])
			?? throw NotFound::entity('oauth_client', $id);
	}


	private function findVisible(TenantContext $ctx, int $id): OAuthClient
	{
		foreach ($this->listClients($ctx) as $dto) {
			if ($dto->id === $id) {
				return $this->em->find(OAuthClient::class, $id) ?? throw NotFound::entity('oauth_client', $id);
			}
		}
		throw NotFound::entity('oauth_client', $id);
	}


	private function findSource(TenantContext $ctx, int $id): OAuthClientSource
	{
		return $this->em->getRepository(OAuthClientSource::class)->findOneBy(['id' => $id, 'accountId' => $ctx->accountId])
			?? throw NotFound::entity('oauth_client_source', $id);
	}


	private function hasConsentInAccount(int $accountId, OAuthClient $client): bool
	{
		return $this->em->getRepository(OAuthConsent::class)->count(['accountId' => $accountId, 'clientIdentifier' => $client->getIdentifier()]) > 0;
	}


	private static function dto(OAuthClient $c): OAuthClientDto
	{
		return new OAuthClientDto(
			$c->getId(), $c->getIdentifier(), $c->getName(), $c->getKind()->value, $c->isConfidential(),
			$c->getRedirectUris(), $c->getScopes(), $c->isActive(), $c->getSourceHost(),
			$c->getMetadataFetchedAt()?->format(\DATE_ATOM),
			$c->getMetadata() === null ? null : Json::encode($c->getMetadata(), pretty: true),
		);
	}
}
