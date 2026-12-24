<?php

declare(strict_types=1);

namespace App\Infrastructure\DocumentImport;

use App\Model\DocumentImport\DocumentParseError;
use App\Model\DocumentImport\SourceFile;


/** Bezpečné čtení ZIP z paměti: limity počtu a velikosti souborů (ochrana před „zip bombou“), bez adresářů. */
final class ZipReader
{
	public const int MaxEntries = 1000;
	public const int MaxEntryBytes = 10 * 1024 * 1024;
	public const int MaxTotalBytes = 50 * 1024 * 1024;


	public static function isZip(string $content): bool
	{
		return str_starts_with($content, "PK\x03\x04");
	}


	/**
	 * @return list<SourceFile> soubory v pořadí archivu (cesta uvnitř archivu jako název)
	 * @throws DocumentParseError
	 */
	public static function entries(string $content, string $filename): array
	{
		$path = tempnam(sys_get_temp_dir(), 'import-zip-');
		if ($path === false || file_put_contents($path, $content) === false) {
			throw new \RuntimeException('Nelze vytvořit dočasný soubor pro ZIP.');
		}
		try {
			$zip = new \ZipArchive;
			if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
				throw DocumentParseError::of('zip_invalid', ['file' => $filename]);
			}
			try {
				if ($zip->numFiles > self::MaxEntries) {
					throw DocumentParseError::of('zip_too_many', ['file' => $filename, 'max' => self::MaxEntries]);
				}
				$files = [];
				$declared = 0;
				$total = 0;
				for ($i = 0; $i < $zip->numFiles; $i++) {
					$stat = $zip->statIndex($i);
					if ($stat === false || str_ends_with($stat['name'], '/')) {
						continue;
					}
					// deklarované velikosti z centrálního adresáře odmítnou velký archiv hned …
					$declared += $stat['size'];
					if ($stat['size'] > self::MaxEntryBytes || $declared > self::MaxTotalBytes) {
						throw DocumentParseError::of('zip_too_large', ['file' => $filename]);
					}
					// … ale rozhodují skutečně rozbalené bajty (deklaraci lze podvrhnout)
					$data = $zip->getFromIndex($i, min(self::MaxEntryBytes, self::MaxTotalBytes - $total) + 1);
					if ($data === false) {
						throw DocumentParseError::of('zip_invalid', ['file' => $filename]);
					}
					$total += strlen($data);
					if (strlen($data) > self::MaxEntryBytes || $total > self::MaxTotalBytes) {
						throw DocumentParseError::of('zip_too_large', ['file' => $filename]);
					}
					$files[] = new SourceFile($stat['name'], $data);
				}
				return $files;
			} finally {
				$zip->close();
			}
		} finally {
			@unlink($path);
		}
	}
}
