<?php

declare(strict_types=1);

namespace App\Application\Expense;

use App\Application\Invoice\InvoiceItemDto;
use App\Application\Invoice\PartyDto;
use App\Application\Invoice\PaymentDto;
use App\Application\Pdf\SpaydBuilder;
use App\Model\Document\DocumentStatus;
use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Application\Shared\ListOf;
use App\Model\Document\Document;
use App\Model\Finance\TaxTreatment;


/** Přijatý doklad (faktura / účtenka od dodavatele): hlavička, dodavatel, položky s DPH, rekapitulace, úhrady. */
final readonly class ReceivedDocumentDto extends Dto
{
	/**
	 * @param list<InvoiceItemDto> $items
	 * @param list<VatSummaryDto> $vatSummary
	 * @param list<PaymentDto> $payments
	 */
	public function __construct(
		public int $id,
		public int $companyId,
		/** invoice = přijatá faktura, receipt = účtenka */
		public string $type,
		/** draft = rozpracovaný / ke schválení, issued = zaevidovaný, cancelled = stornovaný */
		public string $status,
		public string $paymentStatus,
		public bool $overdue,
		/** interní číslo z řady přijatých dokladů (po zaevidování) */
		public ?string $number,
		/** číslo dokladu dodavatele */
		public ?string $supplierNumber,
		public ?string $variableSymbol,
		public ?string $constantSymbol,
		public ?string $specificSymbol,
		public ?int $contactId,
		public PartyDto $supplier,
		public SupplierBankDto $supplierBank,
		public string $issueDate,
		/** DUZP */
		public ?string $taxableSupplyDate,
		public ?string $receivedAt,
		public string $dueDate,
		public string $currency,
		public string $exchangeRate,
		public ?int $paymentMethodId,
		public ?string $paymentMethodCode,
		public ?string $paymentMethodLabel,
		public ?int $categoryId,
		public ?string $categoryName,
		/** přepis uznatelnosti; null = podle kategorie */
		public ?bool $taxDeductible,
		/** výsledná daňová uznatelnost (přepis, jinak daňový režim kategorie) */
		public bool $effectiveTaxDeductible,
		public bool $vatDeductible,
		public int $vatDeductionRatio,
		/** období uplatnění odpočtu YYYY-MM */
		public ?string $vatDeductionPeriod,
		public bool $reverseCharge,
		public bool $pricesIncludeVat,
		public string $subtotal,
		public string $vatTotal,
		public string $roundingAdjustment,
		public string $total,
		public string $nativeTotal,
		public string $paidAmount,
		public string $remainingAmount,
		public ?string $declaredTotal,
		/** spočteno − podle dokladu dodavatele, jen při odchylce nad 1 Kč */
		public ?string $declaredTotalDifference,
		public string $internalNote,
		public ?string $recordedAt,
		public ?string $cancelledAt,
		public ?string $cancelledReason,
		public string $createdAt,
		public string $updatedAt,
		#[ListOf(InvoiceItemDto::class)]
		public array $items,
		#[ListOf(VatSummaryDto::class)]
		public array $vatSummary,
		#[ListOf(PaymentDto::class)]
		public array $payments,
		/** @var list<AttachmentDto> hlavní první */
		#[ListOf(AttachmentDto::class)]
		public array $attachments = [],
		/** QR platba (SPAYD) pro úhradu dodavateli: účet dodavatele, nedoplatek, VS; null = bez IBAN nebo uhrazeno */
		public ?string $spayd = null,
	) {
	}


	public static function from(Document $d, \DateTimeImmutable $today): self
	{
		$method = $d->getPaymentMethod();
		$category = $d->getCategory();
		$difference = $d->declaredTotalDifference();
		return new self(
			id: $d->getId(),
			companyId: $d->getCompany()->getId(),
			type: $d->getType()->value,
			status: $d->getStatus()->value,
			paymentStatus: $d->getPaymentStatus()->value,
			overdue: $d->isOverdue($today),
			number: $d->getNumber(),
			supplierNumber: $d->getSupplierNumber(),
			variableSymbol: $d->getVariableSymbol(),
			constantSymbol: $d->getConstantSymbol(),
			specificSymbol: $d->getSpecificSymbol(),
			contactId: $d->getContact()?->getId(),
			supplier: PartyDto::from($d->getSupplier()),
			supplierBank: SupplierBankDto::from($d->getSupplierBank()),
			issueDate: (string) Formats::date($d->getIssueDate()),
			taxableSupplyDate: Formats::date($d->getTaxableSupplyDate()),
			receivedAt: Formats::date($d->getReceivedAt()),
			dueDate: (string) Formats::date($d->getDueDate()),
			currency: $d->getCurrency(),
			exchangeRate: (string) $d->getExchangeRate(),
			paymentMethodId: $method?->getId(),
			paymentMethodCode: $method?->getCode()->value,
			paymentMethodLabel: $method?->getLabel(),
			categoryId: $category?->getId(),
			categoryName: $category?->getPath(),
			taxDeductible: $d->getTaxDeductible(),
			effectiveTaxDeductible: $d->getTaxDeductible() ?? ($category === null || $category->getTaxTreatment() === TaxTreatment::Taxable),
			vatDeductible: $d->isVatDeductible(),
			vatDeductionRatio: $d->getVatDeductionRatio(),
			vatDeductionPeriod: $d->getVatDeductionPeriod(),
			reverseCharge: $d->isReverseCharge(),
			pricesIncludeVat: $d->pricesIncludeVat(),
			subtotal: Formats::amount($d->getSubtotal()),
			vatTotal: Formats::amount($d->getVatTotal()),
			roundingAdjustment: Formats::amount($d->getRoundingAdjustment()),
			total: Formats::amount($d->getTotal()),
			nativeTotal: Formats::amount($d->getNativeTotal()),
			paidAmount: Formats::amount($d->getPaidAmount()),
			remainingAmount: Formats::amount($d->remainingAmount()),
			declaredTotal: $d->getDeclaredTotal() === null ? null : Formats::amount($d->getDeclaredTotal()),
			declaredTotalDifference: $difference === null ? null : Formats::amount($difference),
			internalNote: $d->getInternalNote(),
			recordedAt: Formats::dateTime($d->getIssuedAt()),
			cancelledAt: Formats::dateTime($d->getCancelledAt()),
			cancelledReason: $d->getCancelledReason(),
			createdAt: (string) Formats::dateTime($d->getCreatedAt()),
			updatedAt: (string) Formats::dateTime($d->getUpdatedAt()),
			items: array_map(InvoiceItemDto::from(...), $d->getItems()),
			vatSummary: array_map(VatSummaryDto::from(...), $d->getVatSummaries()),
			payments: array_map(PaymentDto::from(...), $d->getPayments()),
			attachments: array_map(AttachmentDto::from(...), $d->getAttachments()),
			spayd: self::spayd($d),
		);
	}


	private static function spayd(Document $d): ?string
	{
		$bank = $d->getSupplierBank();
		$remaining = $d->remainingAmount();
		if ($bank->iban === null || $bank->iban === '' || $d->getStatus() !== DocumentStatus::Issued || !$remaining->isPositive()) {
			return null;
		}
		return SpaydBuilder::build(
			iban: $bank->iban,
			bic: $bank->bic,
			amount: Formats::amount($remaining),
			currency: $d->getCurrency(),
			variableSymbol: $d->getVariableSymbol(),
			message: $d->getSupplierNumber() ?? '',
			constantSymbol: $d->getConstantSymbol(),
			specificSymbol: $d->getSpecificSymbol(),
		);
	}


	public function isDraft(): bool
	{
		return $this->status === 'draft';
	}


	public function primaryAttachment(): ?AttachmentDto
	{
		return $this->attachments[0] ?? null;
	}


	public function isReceipt(): bool
	{
		return $this->type === 'receipt';
	}
}
