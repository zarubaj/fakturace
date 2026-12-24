<?php

declare(strict_types=1);

namespace App\Application\Finance;

use App\Application\Schema\ObjectShape;
use App\Application\Schema\S;


/** Tvary vstupů kategorií příjmů a výdajů (a dalších služeb modulu Finance). */
final class FinanceInputs
{
	public const array Directions = ['income', 'expense', 'both'];
	public const array TaxTreatments = ['taxable', 'non_taxable', 'personal', 'transfer'];


	public static function category(): ObjectShape
	{
		return S::object([
			'name' => S::string(100)->required(),
			'isGroup' => S::bool()->default(false)->description('Skupina kategorií – nejde přiřadit na doklad, nese směr a daňový režim pro podkategorie; po založení nejde změnit'),
			'parentId' => S::id()->nullable()->description('Skupina (jen pro kategorii); podkategorie převezme směr a daňový režim skupiny'),
			'direction' => S::enum(self::Directions)->default('expense')->description('income = příjem, expense = výdaj, both = obojí'),
			'taxTreatment' => S::enum(self::TaxTreatments)->default('taxable')->description('taxable = daňový, non_taxable = nedaňový, personal = osobní (výběr/vklad), transfer = průběžná položka'),
			'color' => S::pattern('^#[0-9a-fA-F]{6}$', 7)->nullable()->description('Barva #RRGGBB'),
			'sortOrder' => S::int()->default(0),
			'active' => S::bool()->default(true),
		]);
	}


	public static function categoryDefaults(): ObjectShape
	{
		return S::object([
			'defaultIncomeCategoryId' => S::id()->nullable()->description('Výchozí kategorie vydaných faktur (příjem)'),
			'defaultExpenseCategoryId' => S::id()->nullable()->description('Výchozí kategorie účtenek a přijatých dokladů (výdaj)'),
		]);
	}


	public static function journal(): ObjectShape
	{
		return S::object([
			'year' => S::int(2000, 2100)->nullable()->description('Rok (výchozí letošní), nebo from/to'),
			'month' => S::int(1, 12)->nullable(),
			'from' => S::date()->nullable(),
			'to' => S::date()->nullable(),
			'categoryId' => S::id()->nullable()->description('Jen kategorie (u skupiny i její kategorie)'),
			'bankAccountId' => S::id()->nullable()->description('Jen úhrady a pohyby účtu / pokladny'),
		]);
	}


	public static function stats(): ObjectShape
	{
		return S::object([
			'year' => S::int(2000, 2100)->nullable()->description('Rok, výchozí letošní'),
			'month' => S::int(1, 12)->nullable()->description('Jen měsíc'),
		]);
	}


	public static function categoryFilter(): ObjectShape
	{
		return S::object([
			'direction' => S::enum(self::Directions)->nullable()->description('Jen kategorie použitelné pro směr (income/expense); both = vše'),
			'onlyActive' => S::bool()->default(false),
		]);
	}
}
