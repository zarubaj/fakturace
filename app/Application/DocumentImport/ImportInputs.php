<?php

declare(strict_types=1);

namespace App\Application\DocumentImport;

use App\Application\Schema\ObjectShape;
use App\Application\Schema\S;


final class ImportInputs
{
	/** největší jeden soubor (po dekódování base64); celkovou velikost omezuje i post_max_size serveru */
	public const int MaxFileBytes = 10 * 1024 * 1024;

	public const int MaxFiles = 500;

	/** směry, které import umí (přijaté faktury zatím nemají model dokladu) */
	public const array Directions = ['issued', 'received'];


	/** @param list<string> $formats kódy formátů z DocumentSourceReader */
	public static function import(array $formats): ObjectShape
	{
		return S::object([
			'files' => S::listOf(S::object([
				'filename' => S::string()->required()->description('Název souboru – podle přípony se rozpozná formát (.isdoc, .isdocx, .zip)'),
				'content' => S::base64(self::MaxFileBytes)->required()->description('Obsah souboru v base64 (max. 10 MB); ZIP může obsahovat více dokladů'),
			]))->min(1)->max(self::MaxFiles)->description('Soubory dokladů'),
			'format' => S::enum($formats)->nullable()->description('Formát dokladů; prázdné = rozpoznat podle obsahu'),
			'direction' => S::enum(self::Directions)->default('issued')->description('issued = vydané faktury firmy (dodavatel ve zdroji musí být firma), received = přijaté faktury (odběratel ve zdroji musí být firma; založí se zaevidované přijaté doklady s původním souborem v příloze)'),
			'createContacts' => S::bool()->default(true)->description('Založit kontakty pro odběratele, kteří v adresáři chybí (podle IČO, jinak názvu)'),
			'dryRun' => S::bool()->default(false)->description('true = jen kontrola a náhled, nic se neuloží'),
		]);
	}
}
