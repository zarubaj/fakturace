<?php

declare(strict_types=1);

namespace App\Model\Tax;

use App\Model\Company\LegalForm;
use App\Model\Legislation\LegislationSnapshot;
use App\Model\Tax\Rules\CalculationContext;


/**
 * Výpočet roku OSVČ s výdajovým paušálem: příjmy → výdaje → zisk § 7 → daň (strategie roku) → sociální
 * a zdravotní pojištění → čistý příjem. Vše v brick/money; každý krok je řádek rozpisu.
 */
final class TaxYearCalculator
{
	public function __construct(
		private readonly TaxCalculationRules $rules = new TaxCalculationRules,
	) {
	}


	/** @throws \App\Model\Legislation\MissingLegislation */
	public function calculate(TaxYearInput $input, LegislationSnapshot $parameters): TaxYearResult
	{
		$incomeTaxRules = $this->rules->incomeTax($input->year, LegalForm::Individual);
		$socialRules = $this->rules->social($input->year, LegalForm::Individual);
		$healthRules = $this->rules->health($input->year, LegalForm::Individual);
		$breakdown = new Breakdown;
		$proration = new Proration($input->months);

		$income = $breakdown->add('income', $input->income, ['months' => $input->months]);
		$flat = $parameters->get($input->expenseMethod->parameterKey());
		$rate = $flat->field('rate');
		$cap = $flat->fieldMoney('cap');
		$expenses = $breakdown->add('expenses', Amounts::min(Amounts::times($income, $rate), $cap),
			['income' => $income, 'rate' => $rate, 'cap' => $cap], [$flat->key]);
		$profit = $breakdown->add('profit', Amounts::nonNegative($income->minus($expenses)), ['income' => $income, 'expenses' => $expenses]);

		$context = new CalculationContext($input, $parameters, $proration, $breakdown, $income, $profit);
		$tax = $incomeTaxRules->calculate($context);
		$social = $socialRules->calculate($context);
		$health = $healthRules->calculate($context);

		$net = $breakdown->add('net_income', $income->minus($tax->tax)->minus($social->premium)->minus($health->premium), [
			'income' => $income, 'tax' => $tax->tax, 'social' => $social->premium, 'health' => $health->premium,
		]);
		$strategies = array_map(static fn(object $r): string => substr((string) strrchr('\\' . $r::class, '\\'), 1), [$incomeTaxRules, $socialRules, $healthRules]);
		return new TaxYearResult(
			$input->year, $input->months, $income, $expenses, $profit, $tax, $social, $health, $net,
			$breakdown->lines(), $breakdown->proratedCodes(), $strategies,
			$parameters->fingerprint($strategies), $parameters->usedValues(),
		);
	}
}
