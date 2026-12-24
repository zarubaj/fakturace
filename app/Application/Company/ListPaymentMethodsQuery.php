<?php

declare(strict_types=1);

namespace App\Application\Company;

use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;


final class ListPaymentMethodsQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
	) {
	}


	/** @return list<PaymentMethodDto> */
	public function handle(TenantContext $ctx, bool $onlyActive = false): array
	{
		$ctx->requireScope('settings:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return array_map(PaymentMethodDto::from(...), $this->companies->listPaymentMethods($company->getId(), $onlyActive));
	}
}
