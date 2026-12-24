<?php

declare(strict_types=1);

namespace App\Application\Vat;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Company\CompanyRepository;
use App\Model\Shared\Clock;


/** Smazání chybně zadaného intervalu – jen bez vystavených dokladů v jeho období. */
final class DeleteVatRegistrationHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
		private readonly VatRegistrationGuard $guard,
	) {
	}


	/** @throws ValidationFailed vat_registration.has_documents */
	public function handle(TenantContext $ctx, int $id): void
	{
		$ctx->requireScope('settings:write');
		$this->transaction->run(function () use ($ctx, $id): void {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$this->companies->lock($company);
			$registration = SaveVatRegistrationHandler::find($company, $id);
			$this->guard->assertNoDocumentsIn($company, $registration->getValidFrom(), $registration->getValidTo());
			$payload = SaveVatRegistrationHandler::payload($registration);
			$company->removeVatRegistration($registration, $this->clock->today());
			$this->transaction->flush();
			$this->audit->record($ctx, 'vat_registration.deleted', 'company', $company->getId(), $payload);
		});
	}
}
