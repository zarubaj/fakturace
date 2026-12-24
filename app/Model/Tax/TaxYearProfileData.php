<?php

declare(strict_types=1);

namespace App\Model\Tax;

use Brick\Money\Money;


/** Vstupy uživatele pro rok (všechny částky roční). */
final readonly class TaxYearProfileData
{
	/** @param list<OtherIncome> $otherIncomes */
	public function __construct(
		public ExpenseMethod $expenseMethod,
		public bool $applyTaxpayerCredit,
		public int $childrenCount,
		public array $otherIncomes,
		public Money $mortgageInterest,
		public bool $mortgageContractBefore2021,
		public Money $retirementDps,
		public Money $retirementDipLife,
		public ActivityMonths $activity,
		public ?SideActivityReason $sideActivityReason,
	) {
	}
}
