<?php

declare(strict_types=1);

namespace App\Application\Company;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;


/** Jednotka je na položkách jako text, smazání číselníku doklady neovlivní. */
final class DeleteUnitHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	public function handle(TenantContext $ctx, int $id): void
	{
		$ctx->requireScope('settings:write');
		$this->transaction->run(function () use ($ctx, $id): void {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$unit = $this->companies->getUnit($company->getId(), $id);
			$this->audit->record($ctx, 'unit.deleted', 'unit', $id, ['code' => $unit->getCode()]);
			$this->companies->remove($unit);
		});
	}
}
