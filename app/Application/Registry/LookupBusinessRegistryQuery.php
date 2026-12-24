<?php

declare(strict_types=1);

namespace App\Application\Registry;

use App\Application\Schema\InputValidator;
use App\Application\Shared\TenantContext;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;


/** Údaje subjektu z ARES podle IČO (předvyplnění firmy a odběratele). */
final class LookupBusinessRegistryQuery
{
	public function __construct(
		private readonly BusinessRegistry $registry,
	) {
	}


	/**
	 * @param array<mixed> $input ico
	 * @throws ValidationFailed | NotFound | DomainError registry.unavailable
	 */
	public function handle(TenantContext $ctx, array $input): RegistrySubjectDto
	{
		$ctx->requireScope('contacts:read');
		return $this->lookup((string) InputValidator::validate(RegistryInputs::lookup(), $input)['ico']);
	}


	/**
	 * bez tenantu – registrace (adaptér hlídá, že jde o rozpracovanou registraci)
	 * @throws ValidationFailed | NotFound | DomainError registry.unavailable
	 */
	public function lookup(string $ico): RegistrySubjectDto
	{
		$ico = trim($ico);
		if (!RegistryInputs::isValidIco($ico)) {
			throw ValidationFailed::field('ico', preg_match('~^\d{8}$~D', $ico) ? 'ico_checksum' : 'ico');
		}
		return $this->registry->findByIco($ico) ?? throw NotFound::entity('registry_subject', $ico);
	}
}
