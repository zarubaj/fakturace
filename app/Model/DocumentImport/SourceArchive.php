<?php

declare(strict_types=1);

namespace App\Model\DocumentImport;


/**
 * Obecný archiv s více soubory dokladů (ZIP exportu z jiného systému). Kontejnery konkrétního formátu
 * (ISDOCX) rozbaluje jeho parser – archiv se zkouší až po parserech.
 */
interface SourceArchive
{
	/**
	 * @return list<SourceFile>|null soubory archivu (bez adresářů); null = soubor není tento archiv
	 * @throws DocumentParseError poškozený nebo příliš velký archiv
	 */
	public function unpack(string $content, string $filename): ?array;
}
