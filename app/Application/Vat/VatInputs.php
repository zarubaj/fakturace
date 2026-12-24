<?php

declare(strict_types=1);

namespace App\Application\Vat;

use App\Application\Schema\ObjectShape;
use App\Application\Schema\S;


/** Tvary vstupů registrace k DPH (validace + JSON Schema). */
final class VatInputs
{
	public static function registration(): ObjectShape
	{
		return S::object([
			'status' => S::enum(['payer', 'identified'])->required()->description('payer = plátce DPH, identifikovaná osoba = identified'),
			'validFrom' => S::date()->required()->description('Den, od kterého registrace platí (podle rozhodnutí finančního úřadu)'),
			'validTo' => S::date()->nullable()->description('Poslední den registrace (zrušení), prázdné = trvá'),
			'dic' => S::pattern('^CZ\d{8,10}$', 12)->required()->description('DIČ přidělené k registraci, např. CZ12345678'),
			'taxPeriod' => S::enum(['month', 'quarter'])->nullable()->description('Zdaňovací období plátce (povinné u payer)'),
			'note' => S::text()->nullable(),
		]);
	}


	public static function end(): ObjectShape
	{
		return S::object([
			'validTo' => S::date()->nullable()->description('Poslední den registrace; prázdné = registrace znovu trvá'),
		]);
	}


	public static function status(): ObjectShape
	{
		return S::object([
			'date' => S::date()->nullable()->description('Den YYYY-MM-DD, výchozí dnes'),
		]);
	}


	public static function rates(): ObjectShape
	{
		return S::object([
			'date' => S::date()->nullable()->description('Den YYYY-MM-DD (DUZP dokladu), výchozí dnes'),
			'all' => S::bool()->default(false)->description('true = všechny sazby v historii s platností'),
		]);
	}


	public static function summary(): ObjectShape
	{
		return S::object([
			'period' => S::pattern('^\d{4}-(0[1-9]|1[0-2]|Q[1-4])$', 7)->nullable()->description('Zdaňovací období: měsíc 2027-03, nebo čtvrtletí 2027-Q1; výchozí aktuální podle registrace'),
		]);
	}


	public static function lookup(): ObjectShape
	{
		return S::object([
			'dic' => S::pattern('^CZ\d{8,10}$', 12)->required()->description('DIČ, např. CZ12345678'),
		]);
	}
}
