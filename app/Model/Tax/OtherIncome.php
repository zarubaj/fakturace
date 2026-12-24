<?php

declare(strict_types=1);

namespace App\Model\Tax;

use App\Model\Shared\DomainError;
use Brick\Money\Money;


/** Ostatní příjem zadaný ročně (§ 6, § 10); „skutečná částka k datu“ se v probíhajícím roce nepoměruje. */
final readonly class OtherIncome
{
	public function __construct(
		public OtherIncomeKind $kind,
		public string $label,
		public Money $income,
		public Money $expenses,
		public Money $withheldTax,
		public bool $actualToDate = false,
	) {
		foreach ([$income, $expenses, $withheldTax] as $amount) {
			if ($amount->isNegative()) {
				throw new DomainError('tax.other_income.negative');
			}
		}
		if ($kind === OtherIncomeKind::OtherS10 && !$withheldTax->isZero()) {
			throw new DomainError('tax.other_income.withheld_only_employment');
		}
		if ($kind === OtherIncomeKind::EmploymentS6 && !$expenses->isZero()) {
			throw new DomainError('tax.other_income.expenses_only_other');
		}
	}


	/** @return array{kind: string, label: string, income: string, expenses: string, withheldTax: string, actualToDate: bool} */
	public function toArray(): array
	{
		return [
			'kind' => $this->kind->value,
			'label' => $this->label,
			'income' => (string) $this->income->getAmount(),
			'expenses' => (string) $this->expenses->getAmount(),
			'withheldTax' => (string) $this->withheldTax->getAmount(),
			'actualToDate' => $this->actualToDate,
		];
	}
}
