<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Schema\ObjectShape;
use App\Application\Schema\S;


final class BankInputs
{
	/** největší soubor výpisu (po dekódování base64) */
	public const int MaxFileBytes = 5 * 1024 * 1024;

	public const array Statuses = ['unmatched', 'partial', 'matched', 'ignored', 'categorized'];


	/** @param list<string> $formats kódy formátů z BankStatementReader */
	public static function import(array $formats): ObjectShape
	{
		return S::object([
			'content' => S::base64(self::MaxFileBytes)->required()->description('Obsah souboru výpisu v base64 (max. 5 MB)'),
			'filename' => S::string()->default('vypis')->description('Název souboru (jen pro historii importů)'),
			'format' => S::enum($formats)->nullable()->description('Formát výpisu; prázdné = rozpoznat podle obsahu'),
			'bankAccountId' => S::id()->nullable()->description('Účet firmy; prázdné = podle čísla účtu ve výpisu'),
		]);
	}


	public static function filter(): ObjectShape
	{
		return S::object([
			'bankAccountId' => S::id()->nullable(),
			'status' => S::enum(self::Statuses)->nullable()->description('Stav párování'),
			'direction' => S::enum(['in', 'out'])->nullable()->description('in = příchozí, out = odchozí'),
			'from' => S::date()->nullable(),
			'to' => S::date()->nullable(),
			'importId' => S::id()->nullable()->description('Jen transakce z jednoho importu'),
			'query' => S::string()->nullable()->description('VS, protiúčet, název nebo zpráva'),
			'page' => S::int(1)->default(1),
			'limit' => S::int(1, 100)->default(25),
		]);
	}


	public static function categorize(): ObjectShape
	{
		return S::object([
			'categoryId' => S::id()->nullable()->description('Kategorie (list_categories) pro pohyb bez dokladu; prázdné = zrušit zařazení. Kategorie „Převod mezi vlastními účty“ dohledá a zařadí i protipohyb.'),
			'note' => S::string()->nullable(),
		]);
	}


	public static function rule(): ObjectShape
	{
		return S::object([
			'name' => S::string(100)->required(),
			'categoryId' => S::id()->required()->description('Kategorie, do které pravidlo pohyb zařadí'),
			'direction' => S::enum(['in', 'out', 'any'])->default('any')->description('in = příchozí, out = odchozí'),
			'bankAccountId' => S::id()->nullable()->description('Jen pohyby tohoto účtu firmy'),
			'counterpartyAccount' => S::string(40)->nullable()->description('Protiúčet bez kódu banky; * = libovolné znaky (721-* = předčíslí 721)'),
			'counterpartyBankCode' => S::pattern('^\d{4}$', 4)->nullable(),
			'variableSymbol' => S::pattern('^\d{1,10}$', 10)->nullable(),
			'specificSymbol' => S::pattern('^\d{1,10}$', 10)->nullable(),
			'constantSymbol' => S::pattern('^\d{1,10}$', 10)->nullable(),
			'messageContains' => S::string(100)->nullable()->description('Zpráva nebo název protistrany obsahuje (bez ohledu na diakritiku)'),
			'amountFrom' => S::decimal(2)->nullable()->description('Absolutní částka od'),
			'amountTo' => S::decimal(2)->nullable()->description('Absolutní částka do'),
			'note' => S::string()->nullable()->description('Poznámka k zařazenému pohybu'),
			'priority' => S::int()->default(0)->description('Pořadí – menší dřív'),
			'active' => S::bool()->default(true),
		]);
	}


	public static function settings(): ObjectShape
	{
		return S::object([
			'cardAutoMatch' => S::bool()->default(true)->description('Automaticky párovat platby kartou bez VS s přijatými doklady se způsobem úhrady kartou (přesná částka, datum ±1 den)'),
		]);
	}


	public static function assign(): ObjectShape
	{
		return S::object([
			'documentId' => S::id()->required()->description('Doklad, který platba hradí: u příchozí vydaná faktura, u odchozí přijatý doklad'),
			'amount' => S::decimal(2)->nullable()->description('Přiřazená částka v měně pohybu; prázdné = zbytek transakce, nejvýše nedoplatek faktury'),
			'documentAmount' => S::decimal(2)->nullable()->description('Jen faktura v cizí měně hrazená z CZK pohybu: uhrazená částka v měně faktury; prázdné = celý nedoplatek'),
		]);
	}


	public static function update(): ObjectShape
	{
		return S::object([
			'ignored' => S::bool()->required()->description('true = transakce nesouvisí s fakturami (nepárovat)'),
		]);
	}


	public static function match(): ObjectShape
	{
		return S::object([
			'bankAccountId' => S::id()->nullable()->description('Jen jeden účet; prázdné = všechny účty firmy'),
		]);
	}
}
