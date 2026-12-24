<?php

declare(strict_types=1);

namespace App\Application\NumberSeries;

use App\Application\Schema\ObjectShape;
use App\Application\Schema\S;


final class NumberSeriesInputs
{
	public static function series(): ObjectShape
	{
		return S::object([
			'documentType' => S::enum(['invoice', 'proforma', 'tax_document', 'correction', 'quote', 'order', 'receipt'])->default('invoice'),
			'direction' => S::enum(['issued', 'received'])->default('issued')->description('Řada vydaných (issued), nebo přijatých dokladů (received – přijaté faktury i účtenky); po založení nejde změnit'),
			'code' => S::string(10)->required(),
			'name' => S::string(100)->required(),
			'format' => S::string(50)->required()->description('Placeholdery {YYYY}, {YY}, {MM}, {N…N}; např. {YY}11{NNNNNN}'),
			'resetPeriod' => S::enum(['year', 'month', 'never'])->default('year'),
			'isDefault' => S::bool()->default(false),
			'active' => S::bool()->default(true),
		]);
	}


	public static function lastNumber(): ObjectShape
	{
		return S::object([
			'periodKey' => S::pattern('^(\d{4}|\d{4}-\d{2}|all)$', 7)->required()->description('Období: 2026, 2026-03 nebo all'),
			'lastNumber' => S::int(0)->required()->description('Poslední použité pořadové číslo z předchozího systému'),
		]);
	}
}
