<?php

declare(strict_types=1);

namespace App\Application\Shared;

use App\Model\Audit\AuditChannel;


/**
 * Kdo a v jakém tenantu volá službu. Sestavuje ho adaptér (session na webu, OAuth token v API/MCP, CLI);
 * služby nemají žádný globální „aktuální uživatel“. Firma (companyId) je volitelná – služby nad účtem ji nepotřebují.
 */
final readonly class TenantContext
{
	/** @param list<string>|null $scopes OAuth scopes tokenu; null = bez omezení (web, CLI) */
	public function __construct(
		public int $accountId,
		public ?int $userId,
		public ?int $companyId,
		public AuditChannel $channel,
		public ?string $oauthClientId = null,
		public ?array $scopes = null,
	) {
	}


	public function withCompany(int $companyId): self
	{
		return new self($this->accountId, $this->userId, $companyId, $this->channel, $this->oauthClientId, $this->scopes);
	}


	/** @throws \LogicException služba nad firmou bez zvolené firmy (chyba adaptéru) */
	public function companyId(): int
	{
		return $this->companyId ?? throw new \LogicException('TenantContext bez firmy.');
	}


	/** @throws Forbidden token nemá požadovaný scope */
	public function requireScope(string $scope): void
	{
		if ($this->scopes !== null && !in_array($scope, $this->scopes, true)) {
			throw new Forbidden('auth.scope_missing', ['scope' => $scope]);
		}
	}


	/** @throws Forbidden token nemá žádný z uvedených scopes */
	public function requireAnyScope(string ...$scopes): void
	{
		if ($this->scopes !== null && array_intersect($scopes, $this->scopes) === []) {
			throw new Forbidden('auth.scope_missing', ['scope' => implode(' | ', $scopes)]);
		}
	}
}
