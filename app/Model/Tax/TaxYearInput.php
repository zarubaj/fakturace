<?php

declare(strict_types=1);

namespace App\Model\Tax;

use App\Model\Shared\DomainError;
use Brick\Money\Money;


/**
 * Vstup výpočtu roku: příjmy § 7 (přijaté platby do data „stav k“), počet započítaných měsíců m a profil roku.
 * Částky profilu jsou roční; poměrné rozpočítání dělá kalkulátor (u uzavřeného roku a odhadu je m = 12).
 */
final readonly class TaxYearInput
{
	/** @param list<OtherIncome> $otherIncomes */
	public function __construct(
		public int $year,
		public int $months,
		public Money $income,
		public ExpenseMethod $expenseMethod = ExpenseMethod::Flat60,
		public bool $applyTaxpayerCredit = true,
		public int $childrenCount = 0,
		public array $otherIncomes = [],
		public ?Money $mortgageInterest = null,
		public bool $mortgageContractBefore2021 = false,
		public ?Money $retirementDps = null,
		public ?Money $retirementDipLife = null,
		public ?ActivityMonths $activity = null,
	) {
		if ($months < 1 || $months > 12) {
			throw new DomainError('tax.months_range');
		}
		if ($childrenCount < 0 || $childrenCount > 10) {
			throw new DomainError('tax.children_range');
		}
		if ($income->getCurrency()->getCurrencyCode() !== 'CZK') {
			throw new DomainError('tax.currency');
		}
	}


	public function activity(): ActivityMonths
	{
		return $this->activity ?? ActivityMonths::wholeYear();
	}


	public function mortgageInterest(): Money
	{
		return $this->mortgageInterest ?? Money::zero('CZK');
	}


	public function retirementDps(): Money
	{
		return $this->retirementDps ?? Money::zero('CZK');
	}


	public function retirementDipLife(): Money
	{
		return $this->retirementDipLife ?? Money::zero('CZK');
	}


	/** @return array<string, mixed> vstup pro snapshot uzavřeného roku */
	public function toArray(): array
	{
		return [
			'year' => $this->year,
			'months' => $this->months,
			'income' => (string) $this->income->getAmount(),
			'expenseMethod' => $this->expenseMethod->value,
			'applyTaxpayerCredit' => $this->applyTaxpayerCredit,
			'childrenCount' => $this->childrenCount,
			'otherIncomes' => array_map(static fn(OtherIncome $o): array => $o->toArray(), $this->otherIncomes),
			'mortgageInterest' => (string) $this->mortgageInterest()->getAmount(),
			'mortgageContractBefore2021' => $this->mortgageContractBefore2021,
			'retirementDps' => (string) $this->retirementDps()->getAmount(),
			'retirementDipLife' => (string) $this->retirementDipLife()->getAmount(),
			'activityMonths' => $this->activity()->toArray(),
		];
	}
}
