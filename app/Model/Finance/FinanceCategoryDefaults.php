<?php

declare(strict_types=1);

namespace App\Model\Finance;

use App\Model\Company\Company;


/** Výchozí sada kategorií příjmů a výdajů firmy; plochá, bez skupin. */
final class FinanceCategoryDefaults
{
	public const string ServicesSale = 'services_sale';
	public const string PersonalWithdrawal = 'personal_withdrawal';
	public const string PersonalDeposit = 'personal_deposit';
	public const string Transfer = 'transfer';

	/** kód => [název, směr, režim, barva] */
	public const array Set = [
		'services_sale' => ['Prodej služeb', 'income', 'taxable', '#16a34a'],
		'goods_sale' => ['Prodej zboží', 'income', 'taxable', '#22c55e'],
		'other_income' => ['Ostatní příjmy', 'income', 'taxable', '#84cc16'],
		'personal_deposit' => ['Osobní vklad', 'income', 'personal', '#a3a3a3'],
		'material' => ['Materiál a zboží', 'expense', 'taxable', '#f97316'],
		'software' => ['Software a služby online', 'expense', 'taxable', '#6366f1'],
		'overhead' => ['Provozní režie', 'expense', 'taxable', '#0ea5e9'],
		'travel' => ['Cestovné a doprava', 'expense', 'taxable', '#14b8a6'],
		'professional_services' => ['Služby a subdodávky', 'expense', 'taxable', '#8b5cf6'],
		'bank_fees' => ['Bankovní poplatky', 'expense', 'taxable', '#64748b'],
		'representation' => ['Reprezentace', 'expense', 'non_taxable', '#ec4899'],
		'assets' => ['Pořízení majetku', 'expense', 'non_taxable', '#a16207'],
		'insurance_social' => ['Sociální pojištění OSVČ', 'expense', 'non_taxable', '#dc2626'],
		'insurance_health' => ['Zdravotní pojištění OSVČ', 'expense', 'non_taxable', '#e11d48'],
		'income_tax' => ['Daň z příjmů', 'expense', 'non_taxable', '#b91c1c'],
		'vat_payment' => ['DPH (platba / vratka)', 'both', 'non_taxable', '#9f1239'],
		'personal_withdrawal' => ['Osobní výběr', 'expense', 'personal', '#737373'],
		'transfer' => ['Převod mezi vlastními účty', 'both', 'transfer', '#525252'],
	];


	/** @return list<FinanceCategory> */
	public static function create(Company $company): array
	{
		$categories = [];
		$order = 0;
		foreach (self::Set as $code => [$name, $direction, $treatment, $color]) {
			$order += 10;
			$categories[] = new FinanceCategory($company, new FinanceCategoryData(
				$name, CategoryDirection::from($direction), TaxTreatment::from($treatment), color: $color, sortOrder: $order,
			), $code);
		}
		return $categories;
	}
}
