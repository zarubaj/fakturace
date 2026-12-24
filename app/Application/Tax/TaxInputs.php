<?php

declare(strict_types=1);

namespace App\Application\Tax;

use App\Application\Schema\ObjectShape;
use App\Application\Schema\S;


/** Tvary vstupů Daňového přehledu (validace + JSON Schema pro MCP a OpenAPI). */
final class TaxInputs
{
	public const int MaxOtherIncomes = 20;


	public static function overview(): ObjectShape
	{
		return S::object([
			'asOf' => S::date()->nullable()->description('Stav k datu YYYY-MM-DD (jen probíhající rok; výchozí dnes)'),
			'projection' => S::bool()->default(false)->description('Odhad za celý rok: lineární extrapolace příjmů, plné roční hodnoty (neukládá se)'),
		]);
	}


	public static function legislation(): ObjectShape
	{
		return S::object([
			'legalForm' => S::enum(['individual', 'legal_entity'])->required()
				->description('Právní forma: individual = fyzická osoba (OSVČ), legal_entity = právnická osoba'),
		]);
	}


	public static function profile(): ObjectShape
	{
		return S::object([
			'expenseMethod' => S::enum(['flat_60'])->default('flat_60')->description('Výdaje: flat_60 = paušál 60 % (živnost volná / IT)'),
			'applyTaxpayerCredit' => S::bool()->default(true)->description('Sleva na poplatníka (vypněte, pokud ji uplatňujete u zaměstnavatele)'),
			'childrenCount' => S::int(0, 10)->default(0)->description('Počet dětí pro daňové zvýhodnění (pořadí určuje částku)'),
			'otherIncomes' => S::listOf(S::object([
				'kind' => S::enum(['employment_s6', 'other_s10'])->required()->description('employment_s6 = § 6 zaměstnání, other_s10 = § 10 ostatní'),
				'label' => S::string()->required(),
				'income' => S::decimal()->required()->description('Příjem za rok (u § 6 hrubý)'),
				'expenses' => S::decimal()->default('0')->description('Výdaje (jen § 10)'),
				'withheldTax' => S::decimal()->default('0')->description('Sražené zálohy na daň (jen § 6)'),
				'actualToDate' => S::bool()->default(false)->description('Skutečná částka k datu – v probíhajícím roce se nepoměruje'),
			]))->max(self::MaxOtherIncomes),
			'mortgageInterest' => S::decimal()->default('0')->description('Úroky z úvěru na bydlení za rok'),
			'mortgageContractBefore2021' => S::bool()->default(false)->description('Smlouva uzavřená do 31. 12. 2020 (vyšší limit)'),
			'retirementDps' => S::decimal()->default('0')->description('Příspěvky na doplňkové penzijní spoření za rok'),
			'retirementDipLife' => S::decimal()->default('0')->description('Příspěvky na DIP a soukromé životní pojištění za rok'),
			'activityMonths' => S::listOf(S::enum(['main', 'side', 'none']))->max(12)
				->description('12 hodnot leden–prosinec (main = hlavní, side = vedlejší, none = bez činnosti); prázdné = celý rok hlavní'),
			'sideActivityReason' => S::enum(['employment', 'pension', 'parental', 'care', 'student', 'other'])->nullable()
				->description('Důvod vedlejší činnosti (povinný, je-li některý měsíc side; jen informační)'),
		]);
	}
}
