<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Shared\Dto;
use App\Application\Expense\VatSummaryDto;
use App\Application\Shared\Formats;
use App\Application\Shared\ListOf;
use App\Model\Document\Document;
use App\Model\Document\VatMode;
use App\Model\Document\DocumentType;


/** Faktura nebo výzva k úhradě (type proforma): hlavička, snapshoty stran, součty, položky a platby – shodně pro UI, REST i MCP. */
final readonly class InvoiceDto extends Dto
{
	/**
	 * @param list<string> $tags
	 * @param list<InvoiceItemDto> $items
	 * @param list<PaymentDto> $payments
	 * @param list<VatSummaryDto> $vatSummary
	 * @param list<CorrectionRefDto> $corrections
	 */
	public function __construct(
		public int $id,
		public int $companyId,
		/** invoice | proforma (výzva k úhradě – není účetní ani daňový doklad) */
		public string $type,
		/** draft | issued | cancelled */
		public string $status,
		/** unpaid | partially_paid | paid | overpaid */
		public string $paymentStatus,
		/** po splatnosti (odvozené z due_date, ne stav) */
		public bool $overdue,
		public ?string $number,
		public ?string $variableSymbol,
		public ?string $constantSymbol,
		public ?string $specificSymbol,
		public ?int $contactId,
		public ?int $numberSeriesId,
		public string $issueDate,
		public ?string $taxableSupplyDate,
		public string $dueDate,
		/** období plnění / předplatného od–do (YYYY-MM-DD) */
		public ?string $periodFrom,
		public ?string $periodTo,
		public string $currency,
		public string $exchangeRate,
		public string $language,
		public ?int $paymentMethodId,
		public ?string $paymentMethodCode,
		public ?string $paymentMethodLabel,
		public bool $showBankDetails,
		public bool $showQr,
		public ?int $bankAccountId,
		public string $rounding,
		/** none | with_vat | reverse_charge | eu_reverse_charge | outside_scope | exempt (režim podle stavu firmy k DUZP) */
		public string $vatMode,
		public string $subtotal,
		public string $vatTotal,
		public string $roundingAdjustment,
		public string $total,
		public string $nativeTotal,
		public string $paidAmount,
		public string $remainingAmount,
		public SupplierDto $supplier,
		public PartyDto $customer,
		public string $noteBefore,
		public string $noteFooter,
		public string $internalNote,
		#[ListOf('string')]
		public array $tags,
		/** kategorie příjmu (výchozí pro položky) */
		public ?int $categoryId,
		/** „Skupina › Kategorie“ */
		public ?string $categoryName,
		public ?string $contentHash,
		public ?int $pdfFileId,
		public ?string $pdfTemplateVersion,
		public ?string $issuedAt,
		public ?string $cancelledAt,
		public ?string $cancelledReason,
		public string $createdAt,
		public string $updatedAt,
		/** dávka migrace, ze které faktura pochází (null = vystavená v aplikaci) */
		public ?int $importId,
		/** formát zdroje importu (isdoc …) */
		public ?string $importFormat,
		/** název původního souboru (ke stažení get_invoice_source) */
		public ?string $sourceFilename,
		/** první odeslání odběrateli (e-mail, ruční označení, import); null = neodesláno */
		public ?string $sentAt,
		/** zámek obsahu (odeslání); null = vystavený doklad jde upravit */
		public ?string $lockedAt,
		/** zamčený nebo stornovaný – obsah nelze měnit */
		public bool $locked,
		#[ListOf(InvoiceItemDto::class)]
		public array $items,
		#[ListOf(PaymentDto::class)]
		public array $payments,
		/** výzva → faktura, která ji vyřídila; faktura → výzva, ze které vznikla */
		public ?int $relatedDocumentId = null,
		public ?string $relatedDocumentNumber = null,
		/** invoice | proforma */
		public ?string $relatedDocumentType = null,
		/** výzva: vyřízena fakturou (platby převedeny na fakturu) */
		public ?string $settledAt = null,
		/** výzva: uhrazená částka při vyřízení */
		public ?string $settledAmount = null,
		/** rekapitulace DPH po sazbách (u cizí měny i v Kč); bez DPH prázdná */
		#[ListOf(VatSummaryDto::class)]
		public array $vatSummary = [],
		/** daň v Kč u dokladu v cizí měně */
		public ?string $vatTotalNative = null,
		/** důvod osvobození (režim exempt) */
		public ?string $exemptionReason = null,
		/** opravný daňový doklad: důvod opravy (původní faktura = relatedDocument*) */
		public ?string $correctionReason = null,
		/** faktura: opravné daňové doklady k ní */
		#[ListOf(CorrectionRefDto::class)]
		public array $corrections = [],
		/** faktura neplátce odběrateli s DIČ z jiného státu EU: povinnost registrace identifikované osoby (upozornění) */
		public bool $identificationRequired = false,
	) {
	}


	/** @param list<Document> $corrections opravné doklady k faktuře (načte GetInvoiceQuery) */
	public static function from(Document $d, \DateTimeImmutable $today, array $corrections = []): self
	{
		$method = $d->getPaymentMethod();
		return new self(
			id: $d->getId(),
			companyId: $d->getCompany()->getId(),
			type: $d->getType()->value,
			status: $d->getStatus()->value,
			paymentStatus: $d->getPaymentStatus()->value,
			overdue: $d->isOverdue($today),
			number: $d->getNumber(),
			variableSymbol: $d->getVariableSymbol(),
			constantSymbol: $d->getConstantSymbol(),
			specificSymbol: $d->getSpecificSymbol(),
			contactId: $d->getContact()?->getId(),
			numberSeriesId: $d->getNumberSeries()?->getId(),
			issueDate: (string) Formats::date($d->getIssueDate()),
			taxableSupplyDate: Formats::date($d->getTaxableSupplyDate()),
			dueDate: (string) Formats::date($d->getDueDate()),
			periodFrom: Formats::date($d->getPeriodFrom()),
			periodTo: Formats::date($d->getPeriodTo()),
			currency: $d->getCurrency(),
			exchangeRate: (string) $d->getExchangeRate(),
			language: $d->getLanguage(),
			paymentMethodId: $method?->getId(),
			paymentMethodCode: $method?->getCode()->value,
			paymentMethodLabel: $method?->getLabel(),
			showBankDetails: $method?->showsBankDetails() ?? false,
			showQr: $method?->showsQr() ?? false,
			bankAccountId: $d->getBankAccount()?->getId(),
			rounding: $d->getRounding()->value,
			vatMode: $d->getVatMode()->value,
			subtotal: Formats::amount($d->getSubtotal()),
			vatTotal: Formats::amount($d->getVatTotal()),
			roundingAdjustment: Formats::amount($d->getRoundingAdjustment()),
			total: Formats::amount($d->getTotal()),
			nativeTotal: Formats::amount($d->getNativeTotal()),
			paidAmount: Formats::amount($d->getPaidAmount()),
			remainingAmount: Formats::amount($d->remainingAmount()),
			supplier: SupplierDto::from($d),
			customer: PartyDto::from($d->getCustomer()),
			noteBefore: $d->getNoteBefore(),
			noteFooter: $d->getNoteFooter(),
			internalNote: $d->getInternalNote(),
			tags: $d->getTags(),
			categoryId: $d->getCategory()?->getId(),
			categoryName: $d->getCategory()?->getPath(),
			contentHash: $d->getContentHash(),
			pdfFileId: $d->getPdfFile()?->getId(),
			pdfTemplateVersion: $d->getPdfTemplateVersion(),
			issuedAt: Formats::dateTime($d->getIssuedAt()),
			cancelledAt: Formats::dateTime($d->getCancelledAt()),
			cancelledReason: $d->getCancelledReason(),
			createdAt: (string) Formats::dateTime($d->getCreatedAt()),
			updatedAt: (string) Formats::dateTime($d->getUpdatedAt()),
			importId: $d->getImport()?->getId(),
			importFormat: $d->getImport()?->getFormat(),
			sourceFilename: $d->getSourceFile()?->getFilename(),
			sentAt: Formats::dateTime($d->getSentAt()),
			lockedAt: Formats::dateTime($d->getLockedAt()),
			locked: $d->isLocked(),
			items: array_map(InvoiceItemDto::from(...), $d->getItems()),
			payments: array_map(PaymentDto::from(...), $d->getPayments()),
			relatedDocumentId: $d->getRelatedDocument()?->getId(),
			relatedDocumentNumber: $d->getRelatedDocument()?->getNumber(),
			relatedDocumentType: $d->getRelatedDocument()?->getType()->value,
			settledAt: Formats::dateTime($d->getSettledAt()),
			settledAmount: $d->getSettledAmount() === null ? null : Formats::amount($d->getSettledAmount()),
			vatSummary: array_map(VatSummaryDto::from(...), $d->getVatSummaries()),
			vatTotalNative: $d->getVatTotalNative() === null ? null : Formats::amount($d->getVatTotalNative()),
			exemptionReason: $d->getExemptionReason(),
			correctionReason: $d->getCorrectionReason(),
			corrections: array_map(CorrectionRefDto::from(...), $corrections),
			identificationRequired: $d->getType() === DocumentType::Invoice
				&& VatMode::requiresIdentification($d->getCompany()->vatStatusAt($d->vatDecisiveDate()), $d->getCustomer()->country, $d->getCustomer()->dic),
		);
	}


	public function isImported(): bool
	{
		return $this->importId !== null;
	}


	public function isDraft(): bool
	{
		return $this->status === 'draft';
	}


	public function isProforma(): bool
	{
		return $this->type === 'proforma';
	}


	public function isCorrection(): bool
	{
		return $this->type === 'correction';
	}


	/** výzva vyřízená fakturou */
	public function isSettled(): bool
	{
		return $this->settledAt !== null;
	}


	/** výzva uhrazená celá, ale faktura k ní ještě není (automat vypnutý nebo selhal) */
	public function awaitsInvoice(): bool
	{
		return $this->isProforma() && $this->status === 'issued' && !$this->isSettled() && in_array($this->paymentStatus, ['paid', 'overpaid'], true);
	}


	/** faktura vzniklá z výzvy k úhradě */
	public function isFromProforma(): bool
	{
		return $this->type === 'invoice' && $this->relatedDocumentType === 'proforma';
	}


	/** koncept nebo vystavený nezamčený doklad */
	public function isEditable(): bool
	{
		return !$this->locked;
	}


	public function isSent(): bool
	{
		return $this->sentAt !== null;
	}
}
