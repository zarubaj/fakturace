<?php

declare(strict_types=1);

namespace App\Application\Company;

use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;


/** Údaje firmy (dodavatele). Stav DPH se mění registracemi (SaveVatRegistrationHandler), ne tady. */
final class UpdateCompanySettingsHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @param array<mixed> $input */
	public function handle(TenantContext $ctx, array $input): CompanyDto
	{
		$ctx->requireScope('settings:write');
		$data = CompanyMapper::companyData(InputValidator::validate(CompanyInputs::company(), $input));
		return $this->transaction->run(function () use ($ctx, $data): CompanyDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$company->update($data);
			$this->audit->record($ctx, 'company.updated', 'company', $company->getId());
			return CompanyDto::from($company);
		});
	}
}
