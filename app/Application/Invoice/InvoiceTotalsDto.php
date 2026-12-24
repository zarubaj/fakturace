<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Expense\VatSummaryDto;
use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Application\Shared\ListOf;
use App\Model\Company\VatStatus;
use App\Model\Document\Document;


/** Součty a režim DPH konceptu bez uložení (preview_invoice_totals) – stejný výpočet jako při uložení. */
final readonly class InvoiceTotalsDto extends Dto
{
	/**
	 * @param list<InvoiceItemDto> $items
	 * @param list<VatSummaryDto> $vatSummary
	 */
	public function __construct(
		/** stav firmy vůči DPH k rozhodnému dni (DUZP, jinak datum vystavení): none | identified | payer */
		public string $vatStatus,
		public string $vatMode,
		public ?string $taxableSupplyDate,
		public string $currency,
		public string $exchangeRate,
		public string $subtotal,
		public string $vatTotal,
		public string $roundingAdjustment,
		public string $total,
		public string $nativeTotal,
		public ?string $vatTotalNative,
		#[ListOf(InvoiceItemDto::class)]
		public array $items,
		#[ListOf(VatSummaryDto::class)]
		public array $vatSummary,
	) {
	}


	public static function from(Document $d, VatStatus $status): self
	{
		return new self(
			vatStatus: $status->value,
			vatMode: $d->getVatMode()->value,
			taxableSupplyDate: Formats::date($d->getTaxableSupplyDate()),
			currency: $d->getCurrency(),
			exchangeRate: (string) $d->getExchangeRate(),
			subtotal: Formats::amount($d->getSubtotal()),
			vatTotal: Formats::amount($d->getVatTotal()),
			roundingAdjustment: Formats::amount($d->getRoundingAdjustment()),
			total: Formats::amount($d->getTotal()),
			nativeTotal: Formats::amount($d->getNativeTotal()),
			vatTotalNative: $d->getVatTotalNative() === null ? null : Formats::amount($d->getVatTotalNative()),
			items: array_map(InvoiceItemDto::from(...), $d->getItems()),
			vatSummary: array_map(VatSummaryDto::from(...), $d->getVatSummaries()),
		);
	}
}
