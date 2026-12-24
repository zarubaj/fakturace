<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\Payment\BankTransaction;
use App\Model\Payment\BankTransactionRepository;


/** Detail transakce: přiřazené platby a otevřené faktury k ručnímu přiřazení. */
final class GetBankTransactionQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly BankTransactionRepository $transactions,
		private readonly PaymentMatcher $matcher,
	) {
	}


	public function handle(TenantContext $ctx, int $id): BankTransactionDetailDto
	{
		$ctx->requireScope('bank:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return $this->detail($this->transactions->get($company->getId(), $id));
	}


	/** @internal i pro výstup zápisových služeb */
	public function detail(BankTransaction $transaction): BankTransactionDetailDto
	{
		return new BankTransactionDetailDto(
			BankTransactionDto::from($transaction),
			array_map(TransactionPaymentDto::from(...), $transaction->getPayments()),
			$this->matcher->candidates($transaction),
		);
	}
}
