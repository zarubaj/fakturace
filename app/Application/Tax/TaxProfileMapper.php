<?php

declare(strict_types=1);

namespace App\Application\Tax;

use App\Application\Shared\FieldError;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\DomainError;
use App\Model\Tax\ActivityMonths;
use App\Model\Tax\ActivityType;
use App\Model\Tax\ExpenseMethod;
use App\Model\Tax\OtherIncome;
use App\Model\Tax\OtherIncomeKind;
use App\Model\Tax\SideActivityReason;
use App\Model\Tax\TaxYearProfileData;
use Brick\Money\Money;


/** Validovaný vstup TaxInputs::profile() → TaxYearProfileData (chyby domény jako chyby polí). */
final class TaxProfileMapper
{
	/**
	 * @param array<string, mixed> $v
	 * @throws ValidationFailed
	 */
	public static function data(array $v): TaxYearProfileData
	{
		$errors = [];
		$czk = static fn(mixed $amount): Money => Money::of((string) ($amount ?? '0'), 'CZK');
		$others = [];
		foreach (array_values((array) ($v['otherIncomes'] ?? [])) as $i => $row) {
			$row = (array) $row;
			try {
				$others[] = new OtherIncome(
					OtherIncomeKind::from((string) $row['kind']), (string) $row['label'], $czk($row['income'] ?? null),
					$czk($row['expenses'] ?? null), $czk($row['withheldTax'] ?? null), (bool) ($row['actualToDate'] ?? false),
				);
			} catch (DomainError $e) {
				$field = match ($e->errorCode) {
					'tax.other_income.withheld_only_employment' => 'withheldTax',
					'tax.other_income.expenses_only_other' => 'expenses',
					default => 'income',
				};
				$errors[] = new FieldError("otherIncomes.$i.$field", $e->errorCode);
			}
		}
		$months = array_values((array) ($v['activityMonths'] ?? []));
		$activity = ActivityMonths::wholeYear();
		if ($months !== []) {
			if (count($months) !== 12) {
				$errors[] = new FieldError('activityMonths', 'tax.activity_months.count');
			} else {
				$activity = ActivityMonths::fromArray($months);
			}
		}
		$reason = isset($v['sideActivityReason']) ? SideActivityReason::from((string) $v['sideActivityReason']) : null;
		if ($activity->has(ActivityType::Side) && $reason === null) {
			$errors[] = new FieldError('sideActivityReason', 'tax.side_reason_required');
		}
		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}
		return new TaxYearProfileData(
			ExpenseMethod::from((string) ($v['expenseMethod'] ?? 'flat_60')),
			(bool) ($v['applyTaxpayerCredit'] ?? true),
			(int) ($v['childrenCount'] ?? 0),
			$others,
			$czk($v['mortgageInterest'] ?? null),
			(bool) ($v['mortgageContractBefore2021'] ?? false),
			$czk($v['retirementDps'] ?? null),
			$czk($v['retirementDipLife'] ?? null),
			$activity,
			$reason,
		);
	}
}
