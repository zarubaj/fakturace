<?php

declare(strict_types=1);

namespace App\Model\Tax\Rules;

use App\Model\Legislation\LegislationSnapshot;
use App\Model\Tax\Breakdown;
use App\Model\Tax\Proration;
use App\Model\Tax\TaxYearInput;
use Brick\Money\Money;


/** Společný stav výpočtu pro strategie: vstup, parametry roku, poměrné rozpočítání, rozpis, příjmy a zisk § 7. */
final readonly class CalculationContext
{
	public function __construct(
		public TaxYearInput $input,
		public LegislationSnapshot $parameters,
		public Proration $proration,
		public Breakdown $breakdown,
		public Money $income,
		public Money $profit,
	) {
	}


	/** roční hodnota rozpočítaná na m měsíců; kód se zapíše do seznamu poměrně rozpočítaných hodnot */
	public function prorate(Money $annual, string $code): Money
	{
		if (!$this->proration->isFull() && !$annual->isZero()) {
			$this->breakdown->prorated($code);
		}
		return $this->proration->apply($annual);
	}
}
