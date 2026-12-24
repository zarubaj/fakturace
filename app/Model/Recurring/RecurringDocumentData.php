<?php

declare(strict_types=1);

namespace App\Model\Recurring;

use App\Model\Company\BankAccount;
use App\Model\Company\PaymentMethod;
use App\Model\Contact\Contact;
use App\Model\Document\DocumentType;
use App\Model\Document\VatMode;
use App\Model\Finance\FinanceCategory;
use App\Model\NumberSeries\NumberSeries;


/** Obsah šablony pravidelného dokladu. */
final readonly class RecurringDocumentData
{
	/**
	 * @param list<RecurringItemData> $items
	 * @param list<string> $tags
	 */
	public function __construct(
		public string $name,
		public Contact $contact,
		/** invoice | proforma (výzva k úhradě) */
		public DocumentType $outputType,
		/** null = výchozí řada typu výstupu */
		public ?NumberSeries $numberSeries,
		public string $currency,
		public ?BankAccount $bankAccount,
		public ?PaymentMethod $paymentMethod,
		public int $dueDays,
		public string $noteBefore,
		public string $noteFooter,
		public ?FinanceCategory $category,
		public array $tags,
		public ?string $constantSymbol,
		public ?string $specificSymbol,
		public RecurringIntervalUnit $intervalUnit,
		public int $intervalCount,
		public \DateTimeImmutable $startsOn,
		public ?\DateTimeImmutable $endsOn,
		public ?int $maxOccurrences,
		/** předem: dní před začátkem období, pozadu: dní po konci období */
		public int $issueOffsetDays,
		public bool $billInArrears,
		public RecurringIssueMode $issueMode,
		public array $items,
		/** režim DPH šablony; null = podle stavu k DUZP a odběratele (použije se jen, když ho stav dovolí) */
		public ?VatMode $vatMode = null,
	) {
	}
}
