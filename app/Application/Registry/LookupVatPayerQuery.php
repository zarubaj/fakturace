<?php

declare(strict_types=1);

namespace App\Application\Registry;

use App\Application\Schema\InputValidator;
use App\Application\Shared\TenantContext;
use App\Application\Vat\VatInputs;
use App\Model\Shared\DomainError;


/** Ověření DIČ v Registru plátců DPH: plátce / identifikovaná osoba, nespolehlivost, zveřejněné účty. */
final class LookupVatPayerQuery
{
	public function __construct(
		private readonly VatPayerRegistry $registry,
	) {
	}


	/**
	 * @param array<mixed> $input dic
	 * @throws DomainError vat_registry.unavailable
	 */
	public function handle(TenantContext $ctx, array $input): VatSubjectDto
	{
		$ctx->requireAnyScope('settings:read', 'contacts:read');
		return $this->registry->findByDic((string) InputValidator::validate(VatInputs::lookup(), $input)['dic']);
	}
}
