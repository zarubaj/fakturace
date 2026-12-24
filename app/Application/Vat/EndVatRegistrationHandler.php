<?php

declare(strict_types=1);

namespace App\Application\Vat;

use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Company\CompanyRepository;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/** Zrušení registrace k datu (poslední den plátcovství / identifikace); prázdné datum = registrace znovu trvá. */
final class EndVatRegistrationHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
		private readonly VatRegistrationGuard $guard,
		private readonly ListVatRegistrationsQuery $list,
	) {
	}


	/**
	 * @param array<mixed> $input validTo
	 * @throws ValidationFailed
	 */
	public function handle(TenantContext $ctx, int $id, array $input): VatRegistrationsDto
	{
		$ctx->requireScope('settings:write');
		$validTo = VatRegistrationMapper::date(InputValidator::validate(VatInputs::end(), $input)['validTo'] ?? null, 'validTo');
		$this->transaction->run(function () use ($ctx, $id, $validTo): void {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$this->companies->lock($company);
			$registration = SaveVatRegistrationHandler::find($company, $id);
			try {
				$company->endVatRegistration($registration, $validTo, $this->clock->today());
			} catch (ValidationFailed $e) {
				throw $e;
			} catch (DomainError $e) {
				throw in_array($e->errorCode, ['vat_registration.valid_to_before_from', 'vat_registration.overlap'], true)
					? ValidationFailed::field('validTo', $e->errorCode, $e->params) : $e;
			}
			$this->guard->assertNoConflicts($company, 'validTo');
			$this->transaction->flush();
			$this->audit->record($ctx, 'vat_registration.ended', 'company', $company->getId(), SaveVatRegistrationHandler::payload($registration));
		});
		return $this->list->handle($ctx);
	}
}
