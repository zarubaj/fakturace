<?php

declare(strict_types=1);

namespace App\Application\Company;

use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;


final class ListBankAccountsQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
	) {
	}


	/** @return list<BankAccountDto> */
	public function handle(TenantContext $ctx, bool $onlyActive = false): array
	{
		$ctx->requireScope('settings:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return array_map(BankAccountDto::from(...), $this->companies->listBankAccounts($company->getId(), $onlyActive));
	}
}
