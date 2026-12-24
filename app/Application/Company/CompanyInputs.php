<?php

declare(strict_types=1);

namespace App\Application\Company;

use App\Application\Schema\ObjectShape;
use App\Application\Schema\S;


/** Tvary vstupů služeb firmy a číselníků (validace + JSON Schema). */
final class CompanyInputs
{
	public const string DefaultRegistryText = \App\Model\Company\Company::DefaultRegistryText;


	/** logo firmy do hlavičky PDF (base64) */
	public static function logo(): ObjectShape
	{
		return S::object([
			'filename' => S::string()->required()->description('Název souboru, např. logo.png'),
			'content' => S::base64(CompanyLogoHandler::MaxBytes)->required()->description('Obrázek v base64 – PNG nebo JPG, max. 1 MB a 4000 × 4000 px (v PDF nejvýš 60 × 20 mm vlevo nahoře)'),
		]);
	}


	public static function logoSize(): ObjectShape
	{
		return S::object([
			'size' => S::enum(['small', 'medium', 'large'])->required()
				->description('Největší rozměr loga v PDF: small 36 × 10 mm, medium 48 × 15 mm, large 60 × 20 mm'),
		]);
	}


	public static function company(): ObjectShape
	{
		return S::object([
			'name' => S::string()->required()->description('Jméno a příjmení nebo název'),
			'legalForm' => S::enum(['individual', 'legal_entity'])->default('individual'),
			'ico' => S::pattern('^\d{8}$', 8)->nullable()->description('IČO (8 číslic)'),
			'dic' => S::pattern('^[A-Z]{2}[0-9A-Z]{2,12}$', 12)->nullable()->description('DIČ, např. CZ12345678; plátce DPH a identifikovaná osoba ho mají v registraci k DPH (save_vat_registration), která ho sem synchronizuje'),
			'street' => S::string()->nullable(),
			'city' => S::string()->nullable(),
			'zip' => S::string(20)->nullable(),
			'country' => S::pattern('^[A-Z]{2}$', 2)->default('CZ'),
			'registryText' => S::text()->nullable()->description('Text o zápisu v rejstříku (celá věta)'),
			'email' => S::email()->nullable(),
			'phone' => S::string(50)->nullable(),
			'web' => S::string()->nullable(),
			'defaultDueDays' => S::int(0, 365)->default(14),
			'defaultNoteBefore' => S::text()->nullable(),
			'defaultNoteFooter' => S::text()->nullable(),
		]);
	}


	public static function bankAccount(): ObjectShape
	{
		return S::object([
			'name' => S::string()->required(),
			'type' => S::enum(['bank', 'cash'])->default('bank')->description('bank = bankovní účet, cash = pokladna (bez čísla účtu)'),
			'accountNumber' => S::pattern('^(\d{1,6}-)?\d{2,10}$', 20)->nullable()->description('Číslo účtu vč. předčíslí (povinné u bankovního účtu)'),
			'bankCode' => S::pattern('^\d{4}$', 4)->nullable()->description('Kód banky (povinný u bankovního účtu)'),
			'iban' => S::pattern('^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$', 34)->nullable()->description('Prázdné = dopočítá se z čísla účtu'),
			'bic' => S::pattern('^[A-Z0-9]{8}([A-Z0-9]{3})?$', 11)->nullable(),
			'currency' => S::enum(\App\Application\Currency\Currencies::Supported)->default('CZK')->description('Měna účtu; faktury v cizí měně se vystavují s účtem ve stejné měně'),
			'isDefault' => S::bool()->default(false),
			'active' => S::bool()->default(true),
			'sortOrder' => S::int()->default(0),
			'pairingEnabled' => S::bool()->default(false)->description('Automaticky párovat platby z importovaných výpisů s fakturami'),
		]);
	}


	public static function unit(): ObjectShape
	{
		return S::object([
			'code' => S::string(10)->required(),
			'label' => S::string(50)->required(),
			'sortOrder' => S::int()->default(0),
			'active' => S::bool()->default(true),
		]);
	}


	public static function paymentMethod(): ObjectShape
	{
		return S::object([
			'code' => S::enum(['transfer', 'cash', 'card', 'other'])->required(),
			'label' => S::string(100)->required(),
			'rounding' => S::enum(['none', 'whole_currency'])->default('none'),
			'showBankDetails' => S::bool()->default(false),
			'showQr' => S::bool()->default(false),
			'isDefault' => S::bool()->default(false),
			'active' => S::bool()->default(true),
		]);
	}
}
