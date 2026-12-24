<?php

declare(strict_types=1);

namespace App\Application\Tax;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Application\Shared\ListOf;
use App\Model\Tax\TaxYearProfile;


final readonly class TaxYearProfileDto extends Dto
{
	/**
	 * @param list<OtherIncomeDto> $otherIncomes
	 * @param list<string> $activityMonths
	 */
	public function __construct(
		public int $year,
		public string $expenseMethod,
		public bool $applyTaxpayerCredit,
		public int $childrenCount,
		#[ListOf(OtherIncomeDto::class)]
		public array $otherIncomes,
		public string $mortgageInterest,
		public bool $mortgageContractBefore2021,
		public string $retirementDps,
		public string $retirementDipLife,
		#[ListOf('string')]
		public array $activityMonths,
		public ?string $sideActivityReason,
		public ?string $updatedAt,
	) {
	}


	public static function from(TaxYearProfile $p): self
	{
		return new self(
			$p->getYear(), $p->getExpenseMethod()->value, $p->isTaxpayerCreditApplied(), $p->getChildrenCount(),
			array_map(OtherIncomeDto::from(...), $p->getOtherIncomes()),
			Formats::amount($p->getMortgageInterest()), $p->isMortgageContractBefore2021(),
			Formats::amount($p->getRetirementDps()), Formats::amount($p->getRetirementDipLife()),
			$p->getActivity()->toArray(), $p->getSideActivityReason()?->value, Formats::dateTime($p->getUpdatedAt()),
		);
	}
}
