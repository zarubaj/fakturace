<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Company\CompanyDto;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;


/** Nastavení banky firmy: automatické párování plateb kartou bez variabilního symbolu. */
final class SaveBankSettingsHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @param array<mixed> $input BankInputs::settings() */
	public function handle(TenantContext $ctx, array $input): CompanyDto
	{
		$ctx->requireAnyScope('bank:write', 'settings:write');
		$v = InputValidator::validate(BankInputs::settings(), $input);
		return $this->transaction->run(function () use ($ctx, $v): CompanyDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$company->setBankCardAutoMatch((bool) $v['cardAutoMatch']);
			$this->audit->record($ctx, 'bank.settings_updated', 'company', $company->getId(), ['cardAutoMatch' => (bool) $v['cardAutoMatch']]);
			return CompanyDto::from($company);
		});
	}
}
