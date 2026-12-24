<?php

declare(strict_types=1);

namespace App\Model\Payment;


final readonly class BankTransactionFilter
{
	public function __construct(
		public ?int $bankAccountId = null,
		public ?MatchStatus $status = null,
		/** true = jen příchozí, false = jen odchozí */
		public ?bool $incoming = null,
		public ?\DateTimeImmutable $from = null,
		public ?\DateTimeImmutable $to = null,
		/** VS, protiúčet, název nebo zpráva */
		public ?string $query = null,
		public ?int $importId = null,
	) {
	}
}
