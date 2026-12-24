<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Currency\Currencies;
use App\Application\Schema\ObjectShape;
use App\Application\Schema\S;
use App\Model\Document\VatMode;


final class InvoiceInputs
{
	public const int MaxItems = 200;


	/** InvoiceInput: koncept faktury (create i update – úplná náhrada obsahu) */
	public static function invoice(): ObjectShape
	{
		return S::object([
			'contactId' => S::id()->nullable()->description('Odběratel z kontaktů; jinak inline customer'),
			'customer' => S::object([
				'name' => S::string()->nullable(),
				'ico' => S::pattern('^\d{8}$', 8)->nullable(),
				'dic' => S::pattern('^[A-Z]{2}[0-9A-Z]{2,12}$', 14)->nullable(),
				'street' => S::string()->nullable(),
				'city' => S::string()->nullable(),
				'zip' => S::string(20)->nullable(),
				'country' => S::pattern('^[A-Z]{2}$', 2)->default('CZ'),
				'email' => S::email()->nullable(),
			])->description('Inline odběratel (bez contactId)'),
			'issueDate' => S::date()->nullable()->description('Datum vystavení YYYY-MM-DD, výchozí dnes'),
			'taxableSupplyDate' => S::date()->nullable()->description('DUZP – rozhoduje o režimu DPH (stav registrace k tomuto dni, get_vat_status); výchozí datum vystavení, u plátce s obdobím plnění konec období (nejpozději datum vystavení). Výzva k úhradě DUZP nemá.'),
			'dueDate' => S::date()->nullable()->description('Splatnost, výchozí podle kontaktu / firmy'),
			'paymentMethodId' => S::id()->nullable()->description('Výchozí způsob úhrady firmy'),
			'bankAccountId' => S::id()->nullable()->description('Výchozí účet firmy'),
			'seriesId' => S::id()->nullable()->description('Číselná řada stejného typu dokladu, výchozí řada typu (faktury FV, výzvy k úhradě VU)'),
			'variableSymbol' => S::pattern('^\d{1,10}$', 10)->nullable()->description('Přepis VS; jinak číslice z čísla dokladu'),
			'constantSymbol' => S::pattern('^\d{1,10}$', 10)->nullable(),
			'specificSymbol' => S::pattern('^\d{1,10}$', 10)->nullable(),
			'noteBefore' => S::text()->nullable(),
			'noteFooter' => S::text()->nullable(),
			'categoryId' => S::id()->nullable()->description('Kategorie příjmu (list_categories, direction income); výchozí kategorie firmy'),
			'currency' => S::enum(Currencies::Supported)->default('CZK')->description('Měna dokladu (ceny položek jsou v ní)'),
			'exchangeRate' => S::decimal(6)->nullable()->description('Kurz CZK za 1 jednotku měny; prázdné = kurz ČNB k datu vystavení (DUZP)'),
			'periodFrom' => S::date()->nullable()->description('Období plnění / předplatného od (spolu s periodTo)'),
			'periodTo' => S::date()->nullable()->description('Období plnění / předplatného do (včetně, ≥ periodFrom)'),
			'vatMode' => S::enum(['none', 'with_vat', 'reverse_charge', 'eu_reverse_charge', 'outside_scope', 'exempt'])->nullable()
				->description('Režim DPH; prázdné = podle stavu k DUZP a odběratele (plátce with_vat, odběratel z EU s DIČ eu_reverse_charge, mimo EU outside_scope). Neplátce jen none, identifikovaná osoba none / eu_reverse_charge / outside_scope; nedovolený režim se nahradí výchozím.'),
			'exemptionReason' => S::string()->nullable()->description('Důvod osvobození s odkazem na § (povinné u exempt)'),
			'correctionReason' => S::string()->nullable()->description('Jen opravný daňový doklad: důvod opravy (tiskne se na doklad)'),
			'items' => S::listOf(S::object([
				'name' => S::string()->required(),
				'quantity' => S::decimal(3)->default('1')->description('Množství jako řetězec, max. 3 desetinná místa'),
				'unit' => S::string(10)->default('-'),
				'unitPrice' => S::decimal(2, allowNegative: true)->required()->description('Jednotková cena bez DPH jako řetězec, např. "1234.50"'),
				'vatRate' => S::pattern('^(\d{1,2}|none)$', 4)->nullable()->description('Sazba DPH platná k DUZP (21 / 12 / 0 – list_vat_rates), none = položka mimo DPH; prázdné = základní sazba. Jen u režimu with_vat.'),
				'categoryId' => S::id()->nullable()->description('Kategorie položky, pokud se liší od hlavičky'),
			]))->max(self::MaxItems),
		]);
	}


	/** založení opravného daňového dokladu k faktuře */
	public static function correction(): ObjectShape
	{
		return S::object([
			'reason' => S::string()->required()->description('Důvod opravy, např. „Sleva z ceny – reklamace“, „Vrácení zboží“'),
			'issueDate' => S::date()->nullable()->description('Datum vystavení a DUZP opravy (den uskutečnění opravy), výchozí dnes'),
		]);
	}


	/** ruční vystavení faktury k výzvě k úhradě */
	public static function invoiceFromProforma(): ObjectShape
	{
		return S::object([
			'issueDate' => S::date()->nullable()->description('Datum vystavení faktury, výchozí dnes (číselná řada jde po sobě). DUZP plátce = datum úhrady výzvy.'),
		]);
	}


	/** nastavení výzev k úhradě firmy */
	public static function proformaSettings(): ObjectShape
	{
		return S::object([
			'autoInvoice' => S::bool()->default(true)->description('Po úplné úhradě výzvy automaticky vystavit fakturu'),
			'autoSendInvoice' => S::bool()->default(false)->description('Automaticky vystavenou fakturu hned odeslat e-mailem odběrateli (šablona invoice_from_proforma; vyžaduje SMTP; nejvýše 20 e-mailů na jednu akci a 100 za hodinu)'),
		]);
	}


	/** změna kategorií vystavené (i zamčené) faktury – interní členění */
	public static function categories(): ObjectShape
	{
		return S::object([
			'categoryId' => S::id()->nullable()->description('Kategorie hlavičky; prázdné = bez kategorie'),
			'items' => S::listOf(S::object([
				'position' => S::int(1)->required()->description('Pozice položky (1…)'),
				'categoryId' => S::id()->nullable()->description('Kategorie položky; prázdné = podle hlavičky'),
			]))->max(self::MaxItems)->description('Jen položky, jejichž kategorie se mění'),
		]);
	}


	public static function filter(): ObjectShape
	{
		return S::object([
			'status' => S::enum(['draft', 'issued', 'cancelled'])->nullable(),
			'paymentStatus' => S::enum(['unpaid', 'partially_paid', 'paid', 'overpaid'])->nullable(),
			'overdue' => S::bool()->nullable(),
			'sent' => S::bool()->nullable()->description('true = odeslané, false = vystavené neodeslané'),
			'settled' => S::bool()->nullable()->description('Výzvy k úhradě: true = vyřízené fakturou, false = nevyřízené. Filtry úhrady a po splatnosti vyřízené výzvy vynechávají (paymentStatus paid = uhrazené výzvy čekající na fakturu).'),
			'year' => S::int(2000, 2100)->nullable(),
			'vatMode' => S::enum(self::vatModes())->nullable()->description('Jen doklady v režimu DPH (none = bez DPH)'),
			'query' => S::string()->nullable(),
			'page' => S::int(1)->default(1),
			'limit' => S::int(1, 100)->default(25),
		]);
	}


	public static function payment(): ObjectShape
	{
		return S::object([
			'paidOn' => S::date()->nullable()->description('Datum úhrady, výchozí dnes'),
			'amount' => S::decimal(2)->required()->description('Částka v měně dokladu, např. "1500.00"'),
			'nativeAmount' => S::decimal(2)->nullable()->description('Jen u dokladu v cizí měně: skutečně připsaná částka v CZK (úhrada na CZK účet); prázdné = přepočet kurzem ČNB ke dni úhrady'),
			'bankAccountId' => S::id()->nullable(),
			'paymentMethodId' => S::id()->nullable(),
			'note' => S::text()->nullable(),
		]);
	}


	/** @return list<string> režimy DPH dokladu (VatMode) */
	public static function vatModes(): array
	{
		return array_map(static fn(VatMode $m): string => $m->value, VatMode::cases());
	}


	/** zápočet opravného dokladu proti faktuře téhož odběratele */
	public static function correctionOffset(): ObjectShape
	{
		return S::object([
			'invoiceId' => S::id()->required()->description('Vystavená faktura stejného odběratele a měny, proti které se nevrácená částka opravného dokladu započte (i opravovaná faktura)'),
			'amount' => S::decimal(2)->nullable()->description('Započtená částka (kladně); prázdné = menší z nevrácené části opravného dokladu a nedoplatku faktury'),
			'offsetOn' => S::date()->nullable()->description('Datum zápočtu, výchozí dnes'),
		]);
	}
}
