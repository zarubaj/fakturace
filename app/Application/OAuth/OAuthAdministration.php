<?php

declare(strict_types=1);

namespace App\Application\OAuth;

use App\Application\Shared\TenantContext;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\NotFound;


/**
 * Nastavení → Aplikace (registrovaní klienti, allowlist zdrojů CIMD, CIMD klienti) a
 * Můj účet → Přidělená oprávnění. Implementace v Infrastructure\OAuth (úložiště OAuth).
 */
interface OAuthAdministration
{
	public const array Scopes = ['contacts:read', 'contacts:write', 'invoices:read', 'invoices:write', 'payments:write', 'settings:read', 'settings:write', 'tax:read', 'tax:write', 'bank:read', 'bank:write', 'mail:read', 'mail:write', 'mail:send', 'expenses:read', 'expenses:write'];


	/** @return list<OAuthClientDto> registrovaní klienti účtu + CIMD klienti ze zdrojů účtu */
	public function listClients(TenantContext $ctx): array;


	/** @throws NotFound */
	public function getClient(TenantContext $ctx, int $id): OAuthClientDto;


	/**
	 * Založení / úprava registrovaného klienta: name, confidential, redirectUris (list), scopes (list), active.
	 * @param array<mixed> $input
	 * @return array{client: OAuthClientDto, secret: ?string} secret jen při založení důvěrného klienta
	 * @throws ValidationFailed
	 */
	public function saveClient(TenantContext $ctx, ?int $id, array $input): array;


	/** nový secret důvěrného klienta (zobrazí se jednou) */
	public function regenerateSecret(TenantContext $ctx, int $id): string;


	/** znovu stáhne CIMD dokument */
	public function refreshMetadata(TenantContext $ctx, int $id): OAuthClientDto;


	/** @return list<ClientSourceDto> */
	public function listSources(TenantContext $ctx): array;


	/** @throws ValidationFailed */
	public function addSource(TenantContext $ctx, string $hostPattern): ClientSourceDto;


	public function setSourceEnabled(TenantContext $ctx, int $id, bool $enabled): void;


	public function deleteSource(TenantContext $ctx, int $id): void;


	/** @return list<GrantDto> aktivní souhlasy přihlášeného uživatele v účtu */
	public function listGrants(TenantContext $ctx): array;


	/** odvolání souhlasu zneplatní access i refresh tokeny klienta pro uživatele */
	public function revokeGrant(TenantContext $ctx, int $grantId): void;
}
