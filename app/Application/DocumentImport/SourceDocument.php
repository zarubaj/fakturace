<?php

declare(strict_types=1);

namespace App\Application\DocumentImport;

use App\Model\DocumentImport\ParsedDocument;


/** Výsledek čtení jednoho souboru: rozpoznaný doklad, nebo chyba (kód pro překlad errors.*). */
final readonly class SourceDocument
{
	/** @param array<string, string|int> $errorParams */
	public function __construct(
		/** název souboru, u souboru z archivu „archiv.zip/cesta“ */
		public string $filename,
		/** obsah souboru, ze kterého doklad pochází (archivuje se jako původní soubor) */
		public string $content,
		public ?ParsedDocument $document = null,
		public ?string $errorCode = null,
		public array $errorParams = [],
	) {
	}
}
