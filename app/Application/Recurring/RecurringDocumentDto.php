<?php

declare(strict_types=1);

namespace App\Application\Recurring;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Application\Shared\ListOf;
use App\Model\Recurring\RecurringDocument;


/** Šablona pravidelného dokladu s plánem – shodně pro UI, REST i MCP. */
final readonly class RecurringDocumentDto extends Dto
{
	/**
	 * @param list<string> $tags
	 * @param list<RecurringItemDto> $items
	 * @param array<string, string|int> $lastErrorParams
	 */
	public function __construct(
		public int $id,
		public string $name,
		public int $contactId,
		public string $contactName,
		/** proforma (výzva k úhradě) | invoice */
		public string $outputType,
		public ?int $numberSeriesId,
		public string $currency,
		public ?int $bankAccountId,
		public ?int $paymentMethodId,
		public int $dueDays,
		public string $noteBefore,
		public string $noteFooter,
		public ?int $categoryId,
		#[ListOf('string')]
		public array $tags,
		public ?string $constantSymbol,
		public ?string $specificSymbol,
		/** month | year */
		public string $intervalUnit,
		public int $intervalCount,
		public string $startsOn,
		public ?string $endsOn,
		public ?int $maxOccurrences,
		public int $issueOffsetDays,
		public bool $billInArrears,
		/** draft | issue | issue_and_send */
		public string $issueMode,
		public bool $active,
		/** ukončená (konec nebo počet vystavení) */
		public bool $finished,
		/** příští nevystavené období a den vystavení (null = ukončeno) */
		public ?string $nextPeriodFrom,
		public ?string $nextPeriodTo,
		public ?string $nextIssueOn,
		public int $occurrences,
		public ?string $lastRunAt,
		/** kód chyby posledního běhu (errors.*), vymaže ho úspěšné vystavení nebo obnovení */
		public ?string $lastError,
		/** parametry textu chyby (errors.<lastError>), např. name */
		public array $lastErrorParams,
		/** součet jednoho dokladu bez DPH (položky × cena) */
		public string $total,
		#[ListOf(RecurringItemDto::class)]
		public array $items,
		/** režim DPH; null = podle stavu k DUZP */
		public ?string $vatMode = null,
	) {
	}


	public static function from(RecurringDocument $t): self
	{
		$next = $t->nextPeriod();
		$total = \Brick\Math\BigDecimal::zero();
		foreach ($t->getItems() as $item) {
			$total = $total->plus($item->getQuantity()->multipliedBy($item->getUnitPrice())->toScale(2, \Brick\Math\RoundingMode::HalfUp));
		}
		return new self(
			id: $t->getId(),
			name: $t->getName(),
			contactId: $t->getContact()->getId(),
			contactName: $t->getContact()->getName(),
			outputType: $t->getOutputType()->value,
			numberSeriesId: $t->getNumberSeries()?->getId(),
			currency: $t->getCurrency(),
			bankAccountId: $t->getBankAccount()?->getId(),
			paymentMethodId: $t->getPaymentMethod()?->getId(),
			dueDays: $t->getDueDays(),
			noteBefore: $t->getNoteBefore(),
			noteFooter: $t->getNoteFooter(),
			categoryId: $t->getCategory()?->getId(),
			tags: $t->getTags(),
			constantSymbol: $t->getConstantSymbol(),
			specificSymbol: $t->getSpecificSymbol(),
			intervalUnit: $t->getIntervalUnit()->value,
			intervalCount: $t->getIntervalCount(),
			startsOn: (string) Formats::date($t->getStartsOn()),
			endsOn: Formats::date($t->getEndsOn()),
			maxOccurrences: $t->getMaxOccurrences(),
			issueOffsetDays: $t->getIssueOffsetDays(),
			billInArrears: $t->isBillInArrears(),
			issueMode: $t->getIssueMode()->value,
			active: $t->isActive(),
			finished: $next === null,
			nextPeriodFrom: $next === null ? null : Formats::date($next[0]),
			nextPeriodTo: $next === null ? null : Formats::date($next[1]),
			nextIssueOn: Formats::date($t->getNextIssueOn()),
			occurrences: $t->getOccurrences(),
			lastRunAt: Formats::dateTime($t->getLastRunAt()),
			lastError: $t->getLastError(),
			lastErrorParams: $t->getLastErrorParams(),
			total: (string) $total->toScale(2),
			items: array_map(RecurringItemDto::from(...), $t->getItems()),
			vatMode: $t->getVatMode()?->value,
		);
	}
}
