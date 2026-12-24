<?php

declare(strict_types=1);

namespace App\Application\Expense;

use App\Application\Currency\Currencies;
use App\Application\Schema\ObjectShape;
use App\Application\Schema\S;


/** Tvary vstupů přijatých dokladů (faktury a účtenky od dodavatelů). */
final class ReceivedInputs
{
	public const int MaxItems = 200;


	/** ReceivedDocumentInput: založení i úprava (úplná náhrada obsahu) */
	public static function document(): ObjectShape
	{
		return S::object([
			'type' => S::enum(['invoice', 'receipt'])->default('invoice')->description('invoice = přijatá faktura, receipt = účtenka (bez čísla dodavatele a splatnosti)'),
			'contactId' => S::id()->nullable()->description('Dodavatel z kontaktů; jinak inline supplier'),
			'supplier' => S::object([
				'name' => S::string()->nullable(),
				'ico' => S::pattern('^\d{8}$', 8)->nullable(),
				'dic' => S::pattern('^[A-Z]{2}[0-9A-Z]{2,12}$', 14)->nullable(),
				'street' => S::string()->nullable(),
				'city' => S::string()->nullable(),
				'zip' => S::string(20)->nullable(),
				'country' => S::pattern('^[A-Z]{2}$', 2)->default('CZ'),
				'email' => S::email()->nullable(),
			])->description('Inline dodavatel (bez contactId)'),
			'supplierNumber' => S::string(50)->nullable()->description('Číslo dokladu dodavatele (povinné u faktury)'),
			'issueDate' => S::date()->nullable()->description('Datum vystavení dodavatelem, výchozí dnes'),
			'taxableSupplyDate' => S::date()->nullable()->description('DUZP, výchozí datum vystavení'),
			'receivedAt' => S::date()->nullable()->description('Datum přijetí dokladu, výchozí dnes'),
			'dueDate' => S::date()->nullable()->description('Splatnost; u účtenky = datum vystavení'),
			'paymentMethodId' => S::id()->nullable()->description('Způsob úhrady (převod, hotově, kartou)'),
			'supplierBankAccount' => S::object([
				'accountNumber' => S::pattern('^(\d{1,6}-)?\d{1,10}$', 20)->nullable(),
				'bankCode' => S::pattern('^\d{4}$', 4)->nullable(),
				'iban' => S::pattern('^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$', 34)->nullable(),
				'bic' => S::pattern('^[A-Z0-9]{8}([A-Z0-9]{3})?$', 11)->nullable(),
			])->description('Účet dodavatele pro úhradu; prázdné = výchozí účet kontaktu'),
			'variableSymbol' => S::pattern('^\d{1,10}$', 10)->nullable()->description('VS z dokladu dodavatele'),
			'constantSymbol' => S::pattern('^\d{1,10}$', 10)->nullable(),
			'specificSymbol' => S::pattern('^\d{1,10}$', 10)->nullable(),
			'categoryId' => S::id()->nullable()->description('Kategorie výdaje (list_categories direction expense); výchozí kategorie firmy'),
			'taxDeductible' => S::bool()->nullable()->description('Přepis daňové uznatelnosti kategorie (např. reprezentace); prázdné = podle kategorie'),
			'pricesIncludeVat' => S::bool()->default(false)->description('Ceny položek jsou včetně DPH (základ se dopočítá)'),
			'vatDeductible' => S::bool()->default(true)->description('Nárok na odpočet DPH (plátce; zatím jen uloženo)'),
			'vatDeductionRatio' => S::int(0, 100)->default(100)->description('Poměrný odpočet v %'),
			'reverseCharge' => S::bool()->default(false)->description('Samovyměření (přenesená daňová povinnost)'),
			'declaredTotal' => S::decimal(2)->nullable()->description('Celkem k úhradě podle dokladu dodavatele – kontrola výpočtu (odchylka nad 1 Kč = varování)'),
			'currency' => S::enum(Currencies::Supported)->default('CZK'),
			'exchangeRate' => S::decimal(6)->nullable()->description('Kurz CZK za 1 jednotku; prázdné = kurz ČNB k DUZP'),
			'note' => S::text()->nullable()->description('Interní poznámka'),
			'items' => S::listOf(S::object([
				'name' => S::string()->required(),
				'quantity' => S::decimal(3)->default('1'),
				'unit' => S::string(10)->default('-'),
				'unitPrice' => S::decimal(2, allowNegative: true)->required()->description('Jednotková cena bez DPH (s DPH při pricesIncludeVat)'),
				'vatRate' => S::pattern('^(\d{1,2}|none)$', 4)->default('21')->description('Sazba DPH platná k DUZP dokladu (od 2024 21 / 12 / 0, do 2023 i 15 / 10 – list_vat_rates), none = mimo DPH'),
				'categoryId' => S::id()->nullable()->description('Kategorie položky, pokud se liší od hlavičky'),
			]))->max(self::MaxItems),
		]);
	}


	public static function attachment(): ObjectShape
	{
		return S::object([
			'filename' => S::string()->required()->description('Název souboru, např. faktura.pdf'),
			'content' => S::base64(AttachmentService::MaxBytes)->required()->description('Obsah v base64 – PDF, JPG, PNG; HEIC, AVIF a WebP se převedou na JPG, pokud to server umí (get_upload_formats), max. 10 MB'),
		]);
	}


	/** založení: obsah + volitelně rovnou zaevidovat a přílohy (scan) */
	public static function create(): ObjectShape
	{
		$fields = self::document()->getFields();
		$fields['record'] = S::bool()->default(false)->description('true = rovnou zaevidovat (přidělí interní číslo); false = koncept ke schválení');
		$fields['attachments'] = S::listOf(self::attachment())->max(10)->description('Přílohy – scan / originál dokladu (base64)');
		return S::object($fields);
	}


	public static function filter(): ObjectShape
	{
		return S::object([
			'type' => S::enum(['invoice', 'receipt'])->nullable(),
			'status' => S::enum(['draft', 'issued', 'cancelled'])->nullable()->description('draft = ke schválení / rozpracovaný, issued = zaevidovaný'),
			'paymentStatus' => S::enum(['unpaid', 'partially_paid', 'paid', 'overpaid'])->nullable(),
			'overdue' => S::bool()->nullable(),
			'year' => S::int(2000, 2100)->nullable(),
			'categoryId' => S::id()->nullable(),
			'contactId' => S::id()->nullable(),
			'query' => S::string()->nullable(),
			'page' => S::int(1)->default(1),
			'limit' => S::int(1, 100)->default(25),
		]);
	}
}
