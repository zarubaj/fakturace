<?php

declare(strict_types=1);

namespace App\Application\Tax;

use App\Application\Shared\TenantContext;
use App\Model\Tax\IncomeSource;
use App\Model\Tax\TaxYearRepository;


/** Roky pro přepínač: aktuální rok a zpět do roku první vystavené faktury (a roky s profilem), od nejnovějšího. */
final class ListTaxYearsQuery
{
	public function __construct(
		private readonly TaxYearService $service,
		private readonly TaxYearRepository $taxYears,
		private readonly IncomeSource $incomes,
	) {
	}


	/** @return list<TaxYearSummaryDto> */
	public function handle(TenantContext $ctx): array
	{
		$ctx->requireScope('tax:read');
		$company = $this->service->company($ctx);
		$current = $this->service->currentYear();
		$profiles = $this->taxYears->profileYears($company->getId());
		$years = array_filter([...$this->incomes->activeYears($company->getId()), ...$profiles], static fn(int $y): bool => $y <= $current);
		$first = $years === [] ? $current : min($years);
		return array_map(
			fn(int $year): TaxYearSummaryDto => new TaxYearSummaryDto($year, $this->service->isClosed($year), in_array($year, $profiles, true)),
			range($current, $first),
		);
	}
}
