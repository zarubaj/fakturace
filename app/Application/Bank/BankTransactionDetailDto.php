<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Shared\Dto;
use App\Application\Shared\ListOf;


final readonly class BankTransactionDetailDto extends Dto
{
	/**
	 * @param list<TransactionPaymentDto> $payments
	 * @param list<MatchCandidateDto> $candidates
	 */
	public function __construct(
		public BankTransactionDto $transaction,
		#[ListOf(TransactionPaymentDto::class)]
		public array $payments,
		/** otevřené faktury k přiřazení: nejdřív shoda VS a částky, pak VS, pak částka, pak ostatní */
		#[ListOf(MatchCandidateDto::class)]
		public array $candidates,
	) {
	}
}
