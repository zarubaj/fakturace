<?php

declare(strict_types=1);

namespace App\Application\Upload;


/**
 * Převod nahraných obrázků, které aplikace neukládá přímo (HEIC/HEIF z iPhonu, AVIF, WebP), na JPEG nebo PNG.
 * Co umí, záleží na knihovnách serveru (Imagick, GD) – zjišťuje se za běhu a podle toho UploadFormats povolí nahrání.
 */
interface ImageConverter
{
	/**
	 * Největší obrázek k převodu – rozměry se zjistí z hlavičky ještě před dekódováním. Malý soubor s obřími
	 * rozměry (pixel flood: WebP 16k × 16k má 10 kB) by jinak zabral gigabajty paměti. 50 Mpx pokryje 48Mpx fotky.
	 */
	public const int MaxPixels = 50_000_000;

	/** nejdelší strana převáděného obrázku v px */
	public const int MaxSide = 12_000;


	/** @return list<string> MIME typy zdrojových formátů, které server umí převést (např. image/heic) */
	public function supportedSources(): array;


	/**
	 * @param string $sourceMime jeden z supportedSources()
	 * @param 'image/jpeg'|'image/png' $targetMime
	 * @throws \RuntimeException převod selhal (poškozený soubor, rozměry nad MaxPixels / MaxSide) nebo formát
	 *   není podporovaný
	 */
	public function convert(string $content, string $sourceMime, string $targetMime): string;
}
