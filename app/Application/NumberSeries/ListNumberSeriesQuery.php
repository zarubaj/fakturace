<?php

declare(strict_types=1);

namespace App\Application\NumberSeries;

use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\NumberSeries\NumberSeriesRepository;


final class ListNumberSeriesQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly NumberSeriesRepository $series,
		private readonly NumberSeriesReader $reader,
	) {
	}


	/** @return list<NumberSeriesDto> */
	public function handle(TenantContext $ctx, bool $onlyActive = false): array
	{
		$ctx->requireScope('settings:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return array_map($this->reader->dto(...), $this->series->list($company->getId(), onlyActive: $onlyActive));
	}


	public function get(TenantContext $ctx, int $id): NumberSeriesDto
	{
		$ctx->requireScope('settings:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return $this->reader->dto($this->series->get($company->getId(), $id));
	}
}
