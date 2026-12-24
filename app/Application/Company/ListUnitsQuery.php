<?php

declare(strict_types=1);

namespace App\Application\Company;

use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;


final class ListUnitsQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
	) {
	}


	/** @return list<UnitDto> */
	public function handle(TenantContext $ctx, bool $onlyActive = false): array
	{
		$ctx->requireScope('settings:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return array_map(UnitDto::from(...), $this->companies->listUnits($company->getId(), $onlyActive));
	}
}
