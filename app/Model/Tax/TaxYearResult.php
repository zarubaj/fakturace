<?php

declare(strict_types=1);

namespace App\Model\Tax;

use App\Model\Legislation\LegalValue;
use App\Model\Tax\Rules\HealthInsuranceResult;
use App\Model\Tax\Rules\IncomeTaxResult;
use App\Model\Tax\Rules\SocialInsuranceResult;
use Brick\Math\RoundingMode;
use Brick\Money\Money;


/** Výsledek výpočtu roku s rozpisem, použitými parametry a otiskem pravidel (rules_fingerprint). */
final readonly class TaxYearResult
{
	/**
	 * @param list<BreakdownLine> $breakdown
	 * @param list<string> $prorated kódy poměrně rozpočítaných hodnot
	 * @param list<string> $strategies
	 * @param list<LegalValue> $parameters
	 */
	public function __construct(
		public int $year,
		public int $months,
		public Money $income,
		public Money $expenses,
		public Money $profit,
		public IncomeTaxResult $incomeTax,
		public SocialInsuranceResult $social,
		public HealthInsuranceResult $health,
		public Money $netIncome,
		public array $breakdown,
		public array $prorated,
		public array $strategies,
		public string $rulesFingerprint,
		public array $parameters,
	) {
	}


	/** průměr čistého příjmu na započítaný měsíc */
	public function netMonthly(): Money
	{
		return $this->netIncome->dividedBy($this->months, RoundingMode::HalfUp);
	}


	/** podíl z příjmů v % (1 desetinné místo), null bez příjmů */
	public function share(Money $part): ?string
	{
		if ($this->income->isZero()) {
			return null;
		}
		return (string) $part->getAmount()->multipliedBy(100)->dividedBy($this->income->getAmount(), 1, RoundingMode::HalfUp);
	}


	public function burden(): Money
	{
		return $this->incomeTax->tax->plus($this->social->premium)->plus($this->health->premium);
	}


	/** @return array<string, mixed> serializace pro DTO i snapshot uzavřeného roku (částky jako řetězce) */
	public function toArray(): array
	{
		$m = static fn(?Money $money): ?string => $money === null ? null : (string) $money->getAmount();
		$t = $this->incomeTax;
		return [
			'year' => $this->year,
			'months' => $this->months,
			'income' => $m($this->income),
			'expenses' => $m($this->expenses),
			'profit' => $m($this->profit),
			'otherIncomeBase' => $m($t->otherIncomeBase),
			'taxBaseGross' => $m($t->base),
			'deductions' => $m($t->deductions),
			'taxBase' => $m($t->taxBase),
			'taxBeforeCredits' => $m($t->taxBeforeCredits),
			'taxpayerCredit' => $m($t->taxpayerCredit),
			'childBenefit' => $m($t->childBenefit),
			'childCredit' => $m($t->childCredit),
			'childBonus' => $m($t->childBonus),
			'withheldTax' => $m($t->withheldTax),
			'tax' => $m($t->tax),
			'bonusIncome' => $m($t->bonusIncome),
			'bonusMinIncome' => $m($t->bonusMinIncome),
			'socialParticipation' => $this->social->participation,
			'socialMinimum' => $m($this->social->minimum),
			'socialSideThreshold' => $m($this->social->sideThreshold),
			'socialBase' => $m($this->social->base),
			'social' => $m($this->social->premium),
			'healthMinimum' => $m($this->health->minimum),
			'healthBase' => $m($this->health->base),
			'health' => $m($this->health->premium),
			'netIncome' => $m($this->netIncome),
			'netMonthly' => $m($this->netMonthly()),
			'netShare' => $this->share($this->netIncome),
			'burdenShare' => $this->share($this->burden()),
			'breakdown' => array_map(static fn(BreakdownLine $l): array => $l->toArray(), $this->breakdown),
			'prorated' => $this->prorated,
			'strategies' => $this->strategies,
			'rulesFingerprint' => $this->rulesFingerprint,
			'parameters' => array_map(static fn(LegalValue $v): array => $v->toArray(), $this->parameters),
		];
	}
}
