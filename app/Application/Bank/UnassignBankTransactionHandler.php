<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Shared\AuditLog;
use App\Application\Shared\Formats;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentRepository;
use App\Model\Payment\BankTransactionRepository;
use App\Model\Shared\NotFound;


/** Zrušení přiřazení transakce k faktuře – smaže platbu z transakce a přepočítá úhradu faktury i stav transakce. */
final class UnassignBankTransactionHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly BankTransactionRepository $transactions,
		private readonly GetBankTransactionQuery $query,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	public function handle(TenantContext $ctx, int $transactionId, int $paymentId): BankTransactionDetailDto
	{
		$ctx->requireScope('bank:write');
		$ctx->requireScope('payments:write');
		return $this->transaction->run(function () use ($ctx, $transactionId, $paymentId): BankTransactionDetailDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$transaction = $this->transactions->get($company->getId(), $transactionId);
			$payment = $this->documents->getPayment($company->getId(), $paymentId);
			if ($payment->getBankTransaction() !== $transaction) {
				throw NotFound::entity('payment', $paymentId);
			}
			$document = $payment->getDocument();
			$document->removePayment($payment, unlinkTransaction: true);
			$this->documents->remove($payment);
			$this->transaction->flush();
			$this->audit->record($ctx, 'payment.unassigned', 'document', $document->getId(), [
				'paymentId' => $paymentId,
				'bankTransactionId' => $transactionId,
				'amount' => Formats::amount($payment->getAmount()),
				'paymentStatus' => $document->getPaymentStatus()->value,
			]);
			return $this->query->detail($transaction);
		});
	}
}
