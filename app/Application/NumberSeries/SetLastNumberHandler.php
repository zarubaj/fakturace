<?php

declare(strict_types=1);

namespace App\Application\NumberSeries;

use App\Application\Company\CompanyMapper;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;
use App\Model\NumberSeries\NumberAllocator;
use App\Model\NumberSeries\NumberSeriesRepository;


/** Navázání na číslo z předchozího systému (jen pokud řada v období ještě nemá přidělené číslo). */
final class SetLastNumberHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly NumberSeriesRepository $series,
		private readonly NumberAllocator $allocator,
		private readonly NumberSeriesReader $reader,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @param array<mixed> $input */
	public function handle(TenantContext $ctx, int $seriesId, array $input): NumberSeriesDto
	{
		$ctx->requireScope('settings:write');
		$v = InputValidator::validate(NumberSeriesInputs::lastNumber(), $input);
		$periodKey = CompanyMapper::str($v['periodKey']);
		$lastNumber = (int) $v['lastNumber'];
		return $this->transaction->run(function () use ($ctx, $seriesId, $periodKey, $lastNumber): NumberSeriesDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$series = $this->series->get($company->getId(), $seriesId);
			$this->allocator->setLastNumber($series, $periodKey, $lastNumber);
			$this->audit->record($ctx, 'number_series.last_number_set', 'number_series', $seriesId, ['periodKey' => $periodKey, 'lastNumber' => $lastNumber]);
			return $this->reader->dto($series);
		});
	}
}
