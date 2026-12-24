<?php

declare(strict_types=1);

namespace App\Infrastructure\DocumentImport;

use App\Model\DocumentImport\SourceArchive;
use App\Model\DocumentImport\SourceFile;


/** ZIP s více soubory dokladů (typický hromadný export z jiného fakturačního systému). */
final class ZipSourceArchive implements SourceArchive
{
	public function unpack(string $content, string $filename): ?array
	{
		if (!ZipReader::isZip($content)) {
			return null;
		}
		// systémové soubory macOS a skryté soubory nejsou doklady
		return array_values(array_filter(
			ZipReader::entries($content, $filename),
			static fn(SourceFile $f): bool => !str_starts_with($f->filename, '__MACOSX/') && !str_starts_with(basename($f->filename), '.'),
		));
	}
}
