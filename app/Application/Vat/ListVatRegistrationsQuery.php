<?php

declare(strict_types=1);

namespace App\Application\Vat;

use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\Shared\Clock;


/** Intervaly registrace k DPH firmy a stav k dnešku. */
final class ListVatRegistrationsQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly Clock $clock,
	) {
	}


	public function handle(TenantContext $ctx): VatRegistrationsDto
	{
		$ctx->requireScope('settings:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return new VatRegistrationsDto(
			VatStatusDto::at($company, $this->clock->today()),
			array_map(VatRegistrationDto::from(...), $company->getVatRegistrations()),
		);
	}
}
