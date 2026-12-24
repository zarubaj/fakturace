<?php

declare(strict_types=1);

namespace App\Application\NumberSeries;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;
use App\Model\NumberSeries\NumberSeriesCounterStore;
use App\Model\NumberSeries\NumberSeriesRepository;
use App\Model\Shared\DomainError;


/** Smazat jde jen nepoužitou řadu; použitou lze deaktivovat. */
final class DeleteNumberSeriesHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly NumberSeriesRepository $series,
		private readonly NumberSeriesCounterStore $store,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	public function handle(TenantContext $ctx, int $id): void
	{
		$ctx->requireScope('settings:write');
		$this->transaction->run(function () use ($ctx, $id): void {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$series = $this->series->get($company->getId(), $id);
			if ($this->store->isUsedByDocuments($id)) {
				throw new DomainError('number_series.in_use');
			}
			$this->audit->record($ctx, 'number_series.deleted', 'number_series', $id, ['code' => $series->getCode()]);
			$this->series->remove($series);
		});
	}
}
