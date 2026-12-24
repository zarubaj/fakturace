<?php

declare(strict_types=1);

namespace App\Application\Company;

use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;


final class ListCompaniesQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
	) {
	}


	/** @return list<CompanySummaryDto> */
	public function handle(TenantContext $ctx): array
	{
		return array_map(CompanySummaryDto::from(...), $this->companies->listByAccount($ctx->accountId));
	}
}
