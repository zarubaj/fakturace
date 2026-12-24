<?php

declare(strict_types=1);

namespace App\Application\Tax;

use App\Application\Schema\InputValidator;
use App\Application\Shared\TenantContext;


/**
 * Daňový přehled roku (orientační výpočet): příjmy po měsících, limity; s uloženým profilem i daň, pojistné,
 * čistý příjem a rozpis. Probíhající rok „ke dni“ s poměrným rozpočtem, volitelně odhad za celý rok.
 */
final class GetTaxOverviewQuery
{
	public function __construct(
		private readonly TaxYearService $service,
	) {
	}


	/** @param array<mixed> $input TaxInputs::overview() */
	public function handle(TenantContext $ctx, int $year, array $input = []): TaxOverviewDto
	{
		$ctx->requireScope('tax:read');
		$v = InputValidator::validate(TaxInputs::overview(), $input);
		return $this->service->overview($ctx, $year, isset($v['asOf']) ? (string) $v['asOf'] : null, (bool) ($v['projection'] ?? false));
	}
}
