<?php

declare(strict_types=1);

namespace App\Application\Company;

use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\BankAccount;
use App\Model\Company\CompanyRepository;


/** Založení (id = null) nebo úprava bankovního účtu firmy; výchozí účet je jen jeden. */
final class SaveBankAccountHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @param array<mixed> $input */
	public function handle(TenantContext $ctx, ?int $id, array $input): BankAccountDto
	{
		$ctx->requireScope('settings:write');
		$data = CompanyMapper::bankAccountData(InputValidator::validate(CompanyInputs::bankAccount(), $input));
		return $this->transaction->run(function () use ($ctx, $id, $data): BankAccountDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			if ($id === null) {
				$account = new BankAccount($company, $data);
				$this->companies->add($account);
			} else {
				$account = $this->companies->getBankAccount($company->getId(), $id);
				$account->update($data);
			}
			$existing = $this->companies->listBankAccounts($company->getId());
			if ($data->isDefault) {
				foreach ($existing as $other) {
					if ($other !== $account) {
						$other->unsetDefault();
					}
				}
			}
			$this->transaction->flush();
			$this->audit->record($ctx, $id === null ? 'bank_account.created' : 'bank_account.updated', 'bank_account', $account->getId());
			return BankAccountDto::from($account);
		});
	}
}
