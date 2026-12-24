<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Company\CompanyMapper;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\Formats;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Account\AccountRepository;
use App\Model\Company\CompanyRepository;
use App\Model\Document\Document;
use App\Model\Document\DocumentRepository;
use App\Model\Document\DocumentStatus;
use App\Model\Document\DocumentType;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use Brick\Money\Money;


/**
 * Zápočet opravného daňového dokladu proti faktuře téhož odběratele bez pohybu peněz:
 * dvě platby s poznámkou – záporná na opravném dokladu (vráceno) a kladná na faktuře (uhrazeno), bez bankovního účtu.
 * Žádné automatické zápočty; zrušení = smazání obou plateb.
 */
final class OffsetCorrectionHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly AccountRepository $accounts,
		private readonly DocumentRepository $documents,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	/**
	 * @param array<mixed> $input InvoiceInputs::correctionOffset()
	 * @return InvoiceDto opravný doklad po zápočtu
	 */
	public function handle(TenantContext $ctx, int $correctionId, array $input): InvoiceDto
	{
		$ctx->requireScope('payments:write');
		$v = InputValidator::validate(InvoiceInputs::correctionOffset(), $input);
		$offsetOn = isset($v['offsetOn']) ? Formats::parseDate(CompanyMapper::str($v['offsetOn']), 'offsetOn') : $this->clock->today();
		$correction = $this->transaction->run(function () use ($ctx, $correctionId, $v, $offsetOn): Document {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$correction = $this->documents->get($company->getId(), $correctionId, type: DocumentType::Correction);
			try {
				$invoice = $this->documents->get($company->getId(), (int) $v['invoiceId'], type: DocumentType::Invoice);
			} catch (NotFound) {
				throw ValidationFailed::field('invoiceId', 'not_found');
			}
			if ($correction->getStatus() !== DocumentStatus::Issued || $invoice->getStatus() !== DocumentStatus::Issued) {
				throw new DomainError('payment.document_not_issued');
			}
			if ($invoice->getCurrency() !== $correction->getCurrency()) {
				throw ValidationFailed::field('invoiceId', 'correction.offset.currency_mismatch', ['currency' => $correction->getCurrency()]);
			}
			if (!self::sameCustomer($correction, $invoice)) {
				throw ValidationFailed::field('invoiceId', 'correction.offset.other_customer');
			}
			$refundable = $correction->remainingAmount(); // nevrácená část opravného dokladu
			$due = $invoice->remainingAmount();
			if (!$refundable->isPositive()) {
				throw new DomainError('correction.offset.nothing_to_offset');
			}
			if (!$due->isPositive()) {
				throw ValidationFailed::field('invoiceId', 'correction.offset.invoice_paid');
			}
			$amount = isset($v['amount'])
				? Money::of(CompanyMapper::str($v['amount']), $correction->getCurrency())
				: ($refundable->isLessThan($due) ? $refundable : $due);
			if (!$amount->isPositive()) {
				throw ValidationFailed::field('amount', 'positive');
			}
			if ($amount->isGreaterThan($refundable) || $amount->isGreaterThan($due)) {
				throw ValidationFailed::field('amount', 'correction.offset.exceeds', [
					'refundable' => (string) $refundable->getAmount(), 'due' => (string) $due->getAmount(),
				]);
			}
			$user = $ctx->userId === null ? null : $this->accounts->getUser($ctx->userId);
			$refund = $correction->recordPayment($offsetOn, $amount->negated(), null, null, 'Zápočet s fakturou ' . $invoice->getNumber(), $user);
			$payment = $invoice->recordPayment($offsetOn, $amount, null, null, 'Zápočet s opravným dokladem ' . $correction->getNumber(), $user);
			$this->transaction->flush();
			$this->audit->record($ctx, 'payment.offset', 'document', $correction->getId(), [
				'invoiceId' => $invoice->getId(),
				'amount' => (string) $amount->getAmount(),
				'correctionPaymentId' => $refund->getId(),
				'invoicePaymentId' => $payment->getId(),
				'offsetOn' => Formats::date($offsetOn),
			]);
			return $correction;
		});
		return InvoiceDto::from($correction, $this->clock->today());
	}


	/**
	 * faktury k zápočtu: vystavené s nedoplatkem, stejný odběratel a měna; opravovaná první
	 * @return list<OffsetCandidateDto>
	 */
	public function candidates(TenantContext $ctx, int $correctionId): array
	{
		$ctx->requireScope('invoices:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$correction = $this->documents->get($company->getId(), $correctionId, type: DocumentType::Correction);
		if ($correction->getStatus() !== DocumentStatus::Issued || !$correction->remainingAmount()->isPositive()) {
			return [];
		}
		$original = $correction->getRelatedDocument();
		$open = array_filter(
			$this->documents->listOpen($company->getId(), $correction->getCurrency(), type: DocumentType::Invoice),
			static fn(Document $d): bool => self::sameCustomer($correction, $d),
		);
		usort($open, static fn(Document $a, Document $b): int => ($b === $original) <=> ($a === $original));
		return array_map(static fn(Document $d): OffsetCandidateDto => OffsetCandidateDto::from($d, $d === $original), $open);
	}


	/** stejný odběratel: shodné IČO, jinak stejný kontakt, jinak shodné jméno */
	public static function sameCustomer(Document $a, Document $b): bool
	{
		$x = $a->getCustomer();
		$y = $b->getCustomer();
		if ($x->ico !== null && $x->ico !== '' && $y->ico !== null && $y->ico !== '') {
			return $x->ico === $y->ico;
		}
		if ($a->getContact() !== null && $a->getContact() === $b->getContact()) {
			return true;
		}
		return mb_strtolower(trim($x->name)) === mb_strtolower(trim($y->name));
	}
}
