<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Mail\ProformaInvoiceMailService;
use App\Application\Company\CompanyMapper;
use App\Application\Currency\ExchangeRates;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\Formats;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Account\AccountRepository;
use App\Model\Company\CompanyRepository;
use App\Model\Document\Document;
use App\Model\Document\DocumentDirection;
use App\Model\Document\DocumentRepository;
use App\Model\Document\DocumentType;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use Brick\Math\RoundingMode;
use Brick\Money\Money;


/**
 * Ruční platba vystavené faktury; více plateb i přeplatek povolen. Přepočítá paid_amount a stav úhrady.
 * Doklad v cizí měně: částka v CZK = zadaná připsaná částka (CZK účet), jinak přepočet kurzem ČNB ke dni úhrady.
 */
final class RecordPaymentHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly AccountRepository $accounts,
		private readonly DocumentRepository $documents,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
		private readonly ExchangeRates $rates,
		private readonly IssueInvoiceFromProformaHandler $proformas,
		private readonly ProformaInvoiceMailService $mailer,
	) {
	}


	/** @param array<mixed> $input InvoiceInputs::payment() */
	public function handle(TenantContext $ctx, int $documentId, array $input, IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): InvoiceDto
	{
		$document = $this->record($ctx, $documentId, $input, DocumentDirection::Issued, $kind->documentType());
		$this->mailer->dispatch($ctx); // faktura z uhrazené výzvy – e-mail až po commitu
		return InvoiceDto::from($document, $this->clock->today());
	}


	/**
	 * Platba vydaného i přijatého dokladu (u přijatého je to úhrada dodavateli; datum úhrady = datum výdaje).
	 * @param array<mixed> $input InvoiceInputs::payment()
	 */
	public function record(TenantContext $ctx, int $documentId, array $input, DocumentDirection $direction, ?DocumentType $type = null): Document
	{
		$ctx->requireScope('payments:write');
		$v = InputValidator::validate(InvoiceInputs::payment(), $input);
		$paidOn = isset($v['paidOn']) ? Formats::parseDate(CompanyMapper::str($v['paidOn']), 'paidOn') : $this->clock->today();
		return $this->transaction->run(function () use ($ctx, $documentId, $v, $paidOn, $direction, $type): Document {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$document = $this->documents->get($company->getId(), $documentId, $direction, $type);
			try {
				$bankAccount = isset($v['bankAccountId']) ? $this->companies->getBankAccount($company->getId(), (int) $v['bankAccountId']) : null;
				$method = isset($v['paymentMethodId']) ? $this->companies->getPaymentMethod($company->getId(), (int) $v['paymentMethodId']) : null;
			} catch (NotFound $e) {
				throw ValidationFailed::field($e->params['entity'] === 'bank_account' ? 'bankAccountId' : 'paymentMethodId', 'not_found');
			}
			$amount = Money::of(CompanyMapper::str($v['amount']), $document->getCurrency());
			if (!$amount->isPositive()) {
				throw ValidationFailed::field('amount', 'positive');
			}
			$native = null;
			if ($document->isForeignCurrency()) {
				$native = isset($v['nativeAmount'])
					? Money::of(CompanyMapper::str($v['nativeAmount']), 'CZK')
					: Money::of($amount->getAmount()->multipliedBy($this->rates->rate($document->getCurrency(), $paidOn))->toScale(2, RoundingMode::HalfUp), 'CZK');
				if (!$native->isPositive()) {
					throw ValidationFailed::field('nativeAmount', 'positive');
				}
			}
			if ($document->getType() === DocumentType::Correction) {
				// opravný daňový doklad: zadaná částka = vrácení odběrateli, ukládá se záporně
				$amount = $amount->negated();
				$native = $native?->negated();
			}
			$user = $ctx->userId === null ? null : $this->accounts->getUser($ctx->userId);
			try {
				$payment = $document->recordPayment($paidOn, $amount, $bankAccount, $method, CompanyMapper::strOrNull($v['note'] ?? null) ?? '', $user, nativeAmount: $native);
			} catch (DomainError $e) {
				throw $e->errorCode === 'payment.amount_positive' ? ValidationFailed::field('amount', 'positive') : $e;
			}
			$this->transaction->flush();
			$this->audit->record($ctx, 'payment.recorded', 'document', $documentId, [
				'paymentId' => $payment->getId(),
				'amount' => (string) $amount->getAmount(),
				'nativeAmount' => (string) $payment->getNativeAmount()->getAmount(),
				'paidOn' => Formats::date($paidOn),
				'paymentStatus' => $document->getPaymentStatus()->value,
			]);
			// uhrazená výzva k úhradě → faktura (nastavení firmy)
			$this->proformas->afterPayment($ctx, $document);
			return $document;
		});
	}


	/** „Označit jako zaplacené“ = platba zbývající částky s dnešním datem. */
	public function markAsPaid(TenantContext $ctx, int $documentId, IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): InvoiceDto
	{
		$ctx->requireScope('payments:write');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$document = $this->documents->get($company->getId(), $documentId, type: $kind->documentType());
		$remaining = $document->remainingAmount();
		if ($remaining->isZero()) {
			throw new DomainError('payment.nothing_remaining');
		}
		return $this->handle($ctx, $documentId, [
			'amount' => (string) $remaining->getAmount(),
			'bankAccountId' => $document->getBankAccount()?->getId(),
			'paymentMethodId' => $document->getPaymentMethod()?->getId(),
		], $kind);
	}
}
