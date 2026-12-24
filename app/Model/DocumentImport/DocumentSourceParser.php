<?php

declare(strict_types=1);

namespace App\Model\DocumentImport;


/**
 * Parser jednoho formátu dokladů pro import (ISDOC, později další). Nový formát = nová implementace
 * zaregistrovaná jako služba; výběr podle kódu nebo autodetekcí obstará Application\DocumentImport\DocumentSourceReader.
 *
 * Parser je nezávislý na směru importu: vrací dodavatele i odběratele, o vydané / přijaté faktuře rozhoduje
 * až aplikační služba podle firmy, do které se importuje.
 */
interface DocumentSourceParser
{
	/** stabilní kód formátu pro API a uložený import (např. „isdoc“) */
	public function format(): string;


	/** rozpozná formát podle obsahu souboru (a případně názvu) – levná kontrola bez úplného parsování */
	public function detect(string $content, string $filename): bool;


	/**
	 * Jeden soubor obvykle obsahuje jeden doklad, formát ale může mít i více dokladů v souboru.
	 * @return non-empty-list<ParsedDocument>
	 * @throws DocumentParseError
	 */
	public function parse(string $content, string $filename): array;
}
