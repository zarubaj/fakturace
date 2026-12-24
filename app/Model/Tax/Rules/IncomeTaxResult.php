<?php

declare(strict_types=1);

namespace App\Model\Tax\Rules;

use Brick\Money\Money;


final readonly class IncomeTaxResult
{
	public function __construct(
		/** základ z ostatních příjmů (§ 6 + § 10) */
		public Money $otherIncomeBase,
		/** základ daně před odpočty */
		public Money $base,
		public Money $deductions,
		/** zaokrouhlený základ daně po odpočtech */
		public Money $taxBase,
		public Money $taxBeforeCredits,
		public Money $taxpayerCredit,
		/** nárok na zvýhodnění na děti celkem */
		public Money $childBenefit,
		/** zvýhodnění uplatněné jako sleva */
		public Money $childCredit,
		public Money $childBonus,
		public Money $withheldTax,
		/** daň po slevách, bonusu a sražených zálohách; záporná = přeplatek / bonus k výplatě */
		public Money $tax,
		/** příjmy z výdělečné činnosti (§ 6 + § 7) pro podmínku bonusu */
		public Money $bonusIncome,
		public Money $bonusMinIncome,
	) {
	}
}
