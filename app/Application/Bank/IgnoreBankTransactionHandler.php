<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;
use App\Model\Payment\BankTransactionRepository;


/** Označení příchozí transakce jako nesouvisející s fakturami (nepárovat) a zpět. */
final class IgnoreBankTransactionHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly BankTransactionRepository $transactions,
		private readonly GetBankTransactionQuery $query,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @param array<mixed> $input BankInputs::update() */
	public function handle(TenantContext $ctx, int $transactionId, array $input): BankTransactionDetailDto
	{
		$ctx->requireScope('bank:write');
		$ignored = (bool) InputValidator::validate(BankInputs::update(), $input)['ignored'];
		return $this->transaction->run(function () use ($ctx, $transactionId, $ignored): BankTransactionDetailDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$transaction = $this->transactions->get($company->getId(), $transactionId);
			$transaction->ignore($ignored);
			$this->transaction->flush();
			$this->audit->record($ctx, $ignored ? 'bank_transaction.ignored' : 'bank_transaction.unignored', 'bank_transaction', $transactionId);
			return $this->query->detail($transaction);
		});
	}
}
