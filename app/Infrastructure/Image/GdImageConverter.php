<?php

declare(strict_types=1);

namespace App\Infrastructure\Image;

use App\Application\Upload\ImageConverter;
use App\Application\Upload\UploadFormats;


/**
 * Převod přes GD (bez Imagicku): WebP a AVIF, pokud je GD sestavené s jejich podporou (gd_info). HEIC GD neumí.
 * GD metadata nepřenáší; u JPEG se průhlednost vyplní bílou, PNG ji zachová.
 */
final class GdImageConverter implements ImageConverter
{
	public function supportedSources(): array
	{
		if (!function_exists('gd_info')) {
			return [];
		}
		$info = gd_info();
		$supported = [];
		if (($info['WebP Support'] ?? false) === true) {
			$supported[] = UploadFormats::Webp;
		}
		if (($info['AVIF Support'] ?? false) === true) {
			$supported[] = UploadFormats::Avif;
		}
		return $supported;
	}


	public function convert(string $content, string $sourceMime, string $targetMime): string
	{
		if (!in_array($sourceMime, $this->supportedSources(), true)) {
			throw new \RuntimeException("GD neumí převést $sourceMime.");
		}
		// rozměry z hlavičky před dekódováním (pixel flood) – stejný limit jako Imagick
		$size = @getimagesizefromstring($content);
		if ($size === false) {
			throw new \RuntimeException('Obrázek nejde načíst.');
		}
		ImagickImageConverter::assertSize($size[0], $size[1]);
		$image = @imagecreatefromstring($content);
		if ($image === false) {
			throw new \RuntimeException('Obrázek nejde načíst.');
		}
		ob_start();
		if ($targetMime === UploadFormats::Jpeg) {
			$canvas = imagecreatetruecolor(imagesx($image), imagesy($image));
			imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
			imagecopy($canvas, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
			imagejpeg($canvas, null, 88);
		} else {
			imagealphablending($image, false);
			imagesavealpha($image, true);
			imagepng($image);
		}
		return (string) ob_get_clean();
	}
}
