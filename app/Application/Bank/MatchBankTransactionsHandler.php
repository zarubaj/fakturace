<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Mail\ProformaInvoiceMailService;
use App\Application\Invoice\IssueInvoiceFromProformaHandler;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Account\AccountRepository;
use App\Model\Company\CompanyRepository;
use App\Model\Payment\BankTransactionRepository;
use App\Model\Shared\NotFound;


/**
 * Znovu spárovat nespárované příchozí transakce (např. po vystavení faktur k dřív importovaným platbám).
 * Ruční akce – běží i u účtů s vypnutým automatickým párováním.
 */
final class MatchBankTransactionsHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly AccountRepository $accounts,
		private readonly BankTransactionRepository $transactions,
		private readonly PaymentMatcher $matcher,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly IssueInvoiceFromProformaHandler $proformas,
		private readonly ProformaInvoiceMailService $mailer,
	) {
	}


	/** @param array<mixed> $input BankInputs::match() */
	public function handle(TenantContext $ctx, array $input = []): MatchResultDto
	{
		$ctx->requireScope('bank:write');
		$ctx->requireScope('payments:write');
		$v = InputValidator::validate(BankInputs::match(), $input);
		$result = $this->transaction->run(function () use ($ctx, $v): MatchResultDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$accountId = isset($v['bankAccountId']) ? (int) $v['bankAccountId'] : null;
			if ($accountId !== null) {
				try {
					$this->companies->getBankAccount($company->getId(), $accountId);
				} catch (NotFound) {
					throw ValidationFailed::field('bankAccountId', 'not_found');
				}
			}
			$user = $ctx->userId === null ? null : $this->accounts->getUser($ctx->userId);
			$unmatched = $this->transactions->listUnmatched($company->getId(), $accountId);
			$matched = 0;
			foreach ($unmatched as $transaction) {
				$payment = $this->matcher->autoMatch($transaction, $user);
				if ($payment === null) {
					continue;
				}
				$matched++;
				$this->transaction->flush();
				$this->audit->record($ctx, 'payment.matched', 'document', $payment->getDocument()->getId(), [
					'paymentId' => $payment->getId(),
					'bankTransactionId' => $transaction->getId(),
					'amount' => (string) $payment->getAmount()->getAmount(),
					'paymentStatus' => $payment->getDocument()->getPaymentStatus()->value,
				]);
				// uhrazená výzva k úhradě → faktura (platba pak patří faktuře)
				$this->proformas->afterPayment($ctx, $payment->getDocument());
			}
			return new MatchResultDto(count($unmatched), $matched);
		});
		$this->mailer->dispatch($ctx); // faktury z uhrazených výzev – e-mail až po commitu
		return $result;
	}
}
