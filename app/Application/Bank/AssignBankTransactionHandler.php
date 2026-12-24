<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Mail\ProformaInvoiceMailService;
use App\Application\Company\CompanyMapper;
use App\Application\Invoice\IssueInvoiceFromProformaHandler;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Account\AccountRepository;
use App\Model\Company\CompanyRepository;
use App\Model\Document\Document;
use App\Model\Document\DocumentDirection;
use App\Model\Document\DocumentType;
use App\Model\Document\DocumentRepository;
use App\Model\Payment\BankTransactionRepository;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use Brick\Money\Money;


/**
 * Ruční přiřazení příchozí transakce k vystavené faktuře – vznikne platba s vazbou na transakci. Jedna transakce
 * může hradit více faktur (postupně, každá svou částkou), přeplatek faktury je povolen jako u ruční platby.
 */
final class AssignBankTransactionHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly AccountRepository $accounts,
		private readonly DocumentRepository $documents,
		private readonly BankTransactionRepository $transactions,
		private readonly PaymentMatcher $matcher,
		private readonly GetBankTransactionQuery $query,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly IssueInvoiceFromProformaHandler $proformas,
		private readonly ProformaInvoiceMailService $mailer,
	) {
	}


	/** @param array<mixed> $input BankInputs::assign() */
	public function handle(TenantContext $ctx, int $transactionId, array $input): BankTransactionDetailDto
	{
		$ctx->requireScope('bank:write');
		$ctx->requireScope('payments:write');
		$v = InputValidator::validate(BankInputs::assign(), $input);
		$result = $this->transaction->run(function () use ($ctx, $transactionId, $v): BankTransactionDetailDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$transaction = $this->transactions->get($company->getId(), $transactionId);
			try {
				// příchozí platba hradí vydaný doklad (fakturu nebo výzvu k úhradě), odchozí přijatý doklad nebo vrací
				// peníze k opravnému daňovému dokladu
				$document = $transaction->isIncoming()
					? $this->issuedPayable($company->getId(), (int) $v['documentId'])
					: $this->outgoingTarget($company->getId(), (int) $v['documentId']);
			} catch (NotFound) {
				throw ValidationFailed::field('documentId', 'not_found');
			}
			$rest = $transaction->unassignedAmount();
			if (isset($v['amount'])) {
				$amount = Money::of(CompanyMapper::str($v['amount']), $rest->getCurrency());
			} else {
				// výchozí: zbytek transakce, nejvýše nedoplatek faktury (je-li nějaký)
				// (doklad v cizí měně z CZK pohybu: celý zbytek pohybu, doklad se uhradí celý)
				// (opravný doklad: zbývající = nevrácená část)
				$remaining = $document->getCurrency() === $rest->getCurrency()->getCurrencyCode() ? $document->remainingAmount() : $rest;
				$amount = $remaining->isPositive() && $remaining->isLessThan($rest) ? $remaining : $rest;
			}
			if (!$amount->isPositive()) {
				throw ValidationFailed::field('amount', $rest->isZero() ? 'bank.assign.fully_assigned' : 'positive');
			}
			$user = $ctx->userId === null ? null : $this->accounts->getUser($ctx->userId);
			try {
				$documentAmount = isset($v['documentAmount']) ? Money::of(CompanyMapper::str($v['documentAmount']), $document->getCurrency()) : null;
				$payment = $this->matcher->assign($transaction, $document, $amount, $user, $documentAmount);
			} catch (DomainError $e) {
				throw match ($e->errorCode) {
					'bank.assign.exceeds_transaction' => ValidationFailed::field('amount', $e->errorCode, $e->params),
					'payment.document_not_issued', 'payment.currency_mismatch' => ValidationFailed::field('documentId', $e->errorCode, $e->params),
					default => $e,
				};
			}
			$this->transaction->flush();
			$this->audit->record($ctx, 'payment.assigned', 'document', $document->getId(), [
				'paymentId' => $payment->getId(),
				'bankTransactionId' => $transaction->getId(),
				'amount' => (string) $amount->getAmount(),
				'paymentStatus' => $document->getPaymentStatus()->value,
			]);
			$this->proformas->afterPayment($ctx, $document);
			return $this->query->detail($transaction);
		});
		$this->mailer->dispatch($ctx); // faktury z uhrazených výzev – e-mail až po commitu
		return $result;
	}


	/** @throws NotFound */
	private function outgoingTarget(int $companyId, int $id): Document
	{
		try {
			return $this->documents->get($companyId, $id, DocumentDirection::Received);
		} catch (NotFound) {
			return $this->documents->get($companyId, $id, type: DocumentType::Correction);
		}
	}


	/** @throws NotFound */
	private function issuedPayable(int $companyId, int $id): Document
	{
		try {
			return $this->documents->get($companyId, $id);
		} catch (NotFound) {
			return $this->documents->get($companyId, $id, type: DocumentType::Proforma);
		}
	}
}
