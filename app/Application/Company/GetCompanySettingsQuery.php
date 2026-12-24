<?php

declare(strict_types=1);

namespace App\Application\Company;

use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;


final class GetCompanySettingsQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
	) {
	}


	public function handle(TenantContext $ctx): CompanyDto
	{
		$ctx->requireScope('settings:read');
		return CompanyDto::from($this->companies->get($ctx->accountId, $ctx->companyId()));
	}
}
