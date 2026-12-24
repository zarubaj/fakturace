<?php

declare(strict_types=1);

namespace App\Application\Recurring;

use App\Application\Currency\Currencies;
use App\Application\Invoice\InvoiceInputs;
use App\Application\Schema\ObjectShape;
use App\Application\Schema\S;
use App\Model\Recurring\PeriodPlaceholders;
use App\Model\Recurring\RecurringDocument;


final class RecurringInputs
{
	/** šablona pravidelného dokladu (create i update – úplná náhrada) */
	public static function template(): ObjectShape
	{
		$symbols = implode(', ', array_map(static fn(string $s) => '{' . $s . '}', PeriodPlaceholders::Names));
		return S::object([
			'name' => S::string()->required()->description('Název šablony (např. „Předplatné – ACME“)'),
			'contactId' => S::id()->required()->description('Odběratel z kontaktů – údaje se berou aktuální při každém vystavení'),
			'outputType' => S::enum(['proforma', 'invoice'])->required()->description('Co se pravidelně vystaví: proforma = výzva k úhradě (po úhradě faktura), invoice = rovnou faktura'),
			'seriesId' => S::id()->nullable()->description('Číselná řada typu výstupu; prázdné = výchozí řada'),
			'currency' => S::enum(Currencies::Supported)->default('CZK'),
			'vatMode' => S::enum(['none', 'with_vat', 'reverse_charge', 'eu_reverse_charge', 'outside_scope', 'exempt'])->nullable()
				->description('Režim DPH vystavených dokladů; prázdné = podle stavu firmy k DUZP a odběratele. Režim, který stav k DUZP nedovolí, se nahradí výchozím (neplátce vždy bez DPH).'),
			'bankAccountId' => S::id()->nullable(),
			'paymentMethodId' => S::id()->nullable(),
			'dueDays' => S::int(0, 365)->nullable()->description('Splatnost ve dnech od vystavení; prázdné = podle kontaktu / firmy'),
			'noteBefore' => S::text()->nullable(),
			'noteFooter' => S::text()->nullable(),
			'categoryId' => S::id()->nullable(),
			'tags' => S::listOf(S::string(50))->max(20),
			'constantSymbol' => S::pattern('^\d{1,10}$', 10)->nullable(),
			'specificSymbol' => S::pattern('^\d{1,10}$', 10)->nullable(),
			'intervalUnit' => S::enum(['month', 'year'])->default('month')->description('Jen měsíce a roky'),
			'intervalCount' => S::int(1, RecurringDocument::MaxIntervalCount)->default(1)->description('Po kolika jednotkách (1 měsíčně, 3 čtvrtletně, 6 pololetně, 12 ročně)'),
			'startsOn' => S::date()->required()->description('Začátek prvního období; den v měsíci se drží (31. → poslední den kratšího měsíce)'),
			'endsOn' => S::date()->nullable()->description('Poslední období začíná nejpozději tento den; prázdné = bez konce'),
			'maxOccurrences' => S::int(1)->nullable()->description('Nejvýše tolik vystavených dokladů'),
			'issueOffsetDays' => S::int(0, RecurringDocument::MaxOffsetDays)->default(0)->description('Předem: o kolik dní před začátkem období vystavit; pozadu (billInArrears): kolik dní po konci období'),
			'billInArrears' => S::bool()->default(false)->description('Vystavit až po skončení období (za uplynulé období)'),
			'issueMode' => S::enum(['draft', 'issue', 'issue_and_send'])->default('issue')->description('draft = jen koncept, issue = vystavit, issue_and_send = vystavit a odeslat e-mailem'),
			'items' => S::listOf(S::object([
				'name' => S::string()->required()->description("Text položky, zástupné symboly období: $symbols"),
				'quantity' => S::decimal(3)->default('1'),
				'unit' => S::string(10)->default('-'),
				'unitPrice' => S::decimal(2, allowNegative: true)->required()->description('Cena za jednotku bez DPH'),
				'vatRate' => S::pattern('^(\d{1,2}|none)$', 4)->nullable()->description('Sazba DPH (21 / 12 / 0), none = mimo DPH, prázdné = základní sazba; použije se jen u plátce'),
				'categoryId' => S::id()->nullable(),
			]))->max(InvoiceInputs::MaxItems),
		]);
	}


	public static function preview(): ObjectShape
	{
		return S::object([
			'count' => S::int(1, 24)->default(6)->description('Počet příštích období'),
		]);
	}
}
