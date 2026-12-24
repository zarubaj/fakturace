<?php

declare(strict_types=1);

namespace App\Application\NumberSeries;

use App\Application\Shared\Formats;
use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\NumberSeries\NumberAllocator;
use App\Model\NumberSeries\NumberFormat;
use App\Model\NumberSeries\NumberSeriesRepository;


/** Příští číslo řady k datu vystavení – jen náhled, nic nerezervuje. */
final class PreviewNextNumberQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly NumberSeriesRepository $series,
		private readonly NumberAllocator $allocator,
	) {
	}


	public function handle(TenantContext $ctx, int $seriesId, string $issueDate): NextNumberDto
	{
		$ctx->requireScope('invoices:read');
		$date = Formats::parseDate($issueDate, 'issueDate');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$series = $this->series->get($company->getId(), $seriesId);
		$number = $this->allocator->preview($series, $date);
		return new NextNumberDto($number, NumberFormat::variableSymbolOf($number), $series->periodKey($date));
	}
}
