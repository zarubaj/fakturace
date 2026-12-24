<?php

declare(strict_types=1);

namespace App\Model\Bank;

use Brick\Math\BigDecimal;


/** Výpis z parseru – nezávislý na formátu; neznámé údaje jsou null. */
final readonly class ParsedStatement
{
	/** @param list<ParsedTransaction> $transactions */
	public function __construct(
		public string $format,
		public ?AccountNumber $account,
		public array $transactions,
		public ?string $currency = null,
		public ?string $statementNumber = null,
		public ?\DateTimeImmutable $periodFrom = null,
		public ?\DateTimeImmutable $periodTo = null,
		public ?BigDecimal $openingBalance = null,
		public ?BigDecimal $closingBalance = null,
		public ?string $accountName = null,
	) {
	}
}
