<?php

/**
 * ZipReader: limit celkové velikosti počítá skutečně rozbalené bajty, ne velikosti deklarované v centrálním
 * adresáři (podvržený archiv by jinak obešel limit – „zip bomba“).
 */

declare(strict_types=1);

use App\Infrastructure\DocumentImport\ZipReader;
use App\Model\DocumentImport\DocumentParseError;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

/** @param array<string, string> $files */
$zip = static function (array $files): string {
	$path = (string) tempnam(sys_get_temp_dir(), 'zip-test-');
	$archive = new ZipArchive;
	$archive->open($path, ZipArchive::OVERWRITE);
	foreach ($files as $name => $content) {
		$archive->addFromString($name, $content);
	}
	$archive->close();
	$content = (string) file_get_contents($path);
	unlink($path);
	return $content;
};

// běžný archiv projde
$entries = ZipReader::entries($zip(['a.isdoc' => '<a/>', 'b/c.isdoc' => '<c/>']), 'export.zip');
Assert::same(['a.isdoc', 'b/c.isdoc'], array_map(static fn($f) => $f->filename, $entries));

// 6 × 9 MB = 54 MB nad limitem 50 MB, v centrálním adresáři podvržená velikost 1 bajt
$entry = str_repeat('A', 9 * 1024 * 1024);
$bomb = $zip(array_combine(array_map(static fn($i) => "f$i.isdoc", range(1, 6)), array_fill(0, 6, $entry)));
$offset = 0;
while (($offset = strpos($bomb, "PK\x01\x02", $offset)) !== false) {
	$bomb = substr_replace($bomb, pack('V', 1), $offset + 24, 4);
	$offset += 4;
}
$e = Assert::exception(fn() => ZipReader::entries($bomb, 'bomba.zip'), DocumentParseError::class);
Assert::same('import.parse.zip_too_large', $e->errorCode);
