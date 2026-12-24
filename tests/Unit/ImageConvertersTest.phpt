<?php

/**
 * Skutečné převodníky obrázků: GD (WebP, AVIF vygenerované za běhu), Imagick (fixtura HEIC, WebP s průhledností)
 * a jejich kombinace. Výsledek je platný JPEG / PNG se stejnými rozměry, u JPEG průhlednost vyplněná bílou.
 * Co knihovny serveru neumí, se přeskočí – vývojový a produkční image (docker/php-setup.sh) umí všechno.
 */

declare(strict_types=1);

use App\Application\Upload\UploadFormats;
use App\Infrastructure\Image\CompositeImageConverter;
use App\Infrastructure\Image\GdImageConverter;
use App\Infrastructure\Image\ImagickImageConverter;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

/** obrázek 40 × 30: levá polovina oranžová, pravá průhledná */
$source = static function (): GdImage {
	$image = imagecreatetruecolor(40, 30);
	imagealphablending($image, false);
	imagesavealpha($image, true);
	imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
	imagefilledrectangle($image, 0, 0, 19, 29, (int) imagecolorallocate($image, 245, 166, 35));
	return $image;
};
$encode = static function (callable $writer) use ($source): string {
	ob_start();
	$writer($source());
	return (string) ob_get_clean();
};
/** @return array{string, int, int, array{int, int, int, int}} MIME, šířka, výška a barva RGBA pixelu vpravo */
$inspect = static function (string $content): array {
	$size = getimagesizefromstring($content);
	Assert::notSame(false, $size);
	$image = imagecreatefromstring($content);
	Assert::notSame(false, $image);
	$c = imagecolorsforindex($image, imagecolorat($image, 35, 15));
	return [$size['mime'], $size[0], $size[1], [$c['red'], $c['green'], $c['blue'], $c['alpha']]];
};

$gd = new GdImageConverter;
$imagick = new ImagickImageConverter;
$composite = new CompositeImageConverter([$imagick, $gd]);
Assert::same(array_values(array_unique([...$imagick->supportedSources(), ...$gd->supportedSources()])), $composite->supportedSources());
Assert::exception(fn() => (new CompositeImageConverter([]))->convert('x', UploadFormats::Heic, UploadFormats::Jpeg), RuntimeException::class);

// GD: WebP a AVIF
foreach ([UploadFormats::Webp => 'imagewebp', UploadFormats::Avif => 'imageavif'] as $mime => $writer) {
	if (!in_array($mime, $gd->supportedSources(), true)) {
		continue;
	}
	$content = $encode(static fn(GdImage $i) => $writer($i, null, 90));
	Assert::same($mime, UploadFormats::detect($content));
	[$type, $w, $h, $right] = $inspect($gd->convert($content, $mime, UploadFormats::Jpeg));
	Assert::same(['image/jpeg', 40, 30], [$type, $w, $h]);
	Assert::true(min(array_slice($right, 0, 3)) > 240, 'průhlednost v JPEG = bílá'); // komprese může barvu posunout
	[$type, , , $right] = $inspect($gd->convert($content, $mime, UploadFormats::Png));
	Assert::same('image/png', $type);
	Assert::same(127, $right[3], 'PNG zachová průhlednost');
}
Assert::exception(fn() => $gd->convert('nic', UploadFormats::Heic, UploadFormats::Jpeg), RuntimeException::class);

// Imagick: HEIC z iPhonu (fixtura 64 × 48) a WebP
if (in_array(UploadFormats::Heic, $imagick->supportedSources(), true)) {
	$heic = (string) file_get_contents(__DIR__ . '/../Fixtures/images/sample.heic');
	$jpeg = $imagick->convert($heic, UploadFormats::Heic, UploadFormats::Jpeg);
	Assert::same([UploadFormats::Jpeg, 64, 48], array_slice($inspect($jpeg), 0, 3));
	Assert::same([UploadFormats::Png, 64, 48], array_slice($inspect($imagick->convert($heic, UploadFormats::Heic, UploadFormats::Png)), 0, 3));
	Assert::exception(fn() => $imagick->convert(substr($heic, 0, 100), UploadFormats::Heic, UploadFormats::Jpeg), RuntimeException::class);
	Assert::same(64, $inspect($composite->convert($heic, UploadFormats::Heic, UploadFormats::Jpeg))[1]);
}
if (in_array(UploadFormats::Webp, $imagick->supportedSources(), true) && function_exists('imagewebp')) {
	$webp = $encode(static fn(GdImage $i) => imagewebp($i, null, 100));
	[$type, $w, , $right] = $inspect($imagick->convert($webp, UploadFormats::Webp, UploadFormats::Jpeg));
	Assert::same(['image/jpeg', 40], [$type, $w]);
	Assert::true(min(array_slice($right, 0, 3)) > 240, 'průhlednost v JPEG = bílá');
}
Assert::exception(fn() => $imagick->convert('nic', 'image/bmp', UploadFormats::Jpeg), RuntimeException::class);

// pixel flood: malý soubor s obřími rozměry v hlavičce se odmítne před dekódováním
Assert::noError(fn() => ImagickImageConverter::assertSize(8000, 6000)); // 48 Mpx fotka
Assert::exception(fn() => ImagickImageConverter::assertSize(11000, 5000), RuntimeException::class, '%a%příliš velký%a%');
Assert::exception(fn() => ImagickImageConverter::assertSize(13000, 100), RuntimeException::class, '%a%příliš velký%a%');
if (function_exists('imagewebp')) {
	$small = $encode(static fn(GdImage $i) => imagewebp($i, null, 80));
	$vp8x = 'VP8X' . pack('V', 10) . "\x00\x00\x00\x00" . substr(pack('V', 16000 - 1), 0, 3) . substr(pack('V', 16000 - 1), 0, 3);
	$body = 'WEBP' . $vp8x . substr($small, 12);
	$flood = 'RIFF' . pack('V', strlen($body)) . $body;
	Assert::same([16000, 16000], array_slice((array) getimagesizefromstring($flood), 0, 2));
	Assert::exception(fn() => $gd->convert($flood, UploadFormats::Webp, UploadFormats::Png), RuntimeException::class, '%a%příliš velký%a%');
	if (in_array(UploadFormats::Webp, $imagick->supportedSources(), true)) {
		Assert::exception(fn() => $imagick->convert($flood, UploadFormats::Webp, UploadFormats::Png), RuntimeException::class);
	}
}
