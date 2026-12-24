<?php

declare(strict_types=1);

namespace App\Application\Upload;


/**
 * Které soubory jde nahrát: formáty, které aplikace ukládá přímo (přílohy PDF/JPG/PNG, logo PNG/JPG), plus
 * obrázky, které server umí převést (ImageConverter – HEIC/HEIF, AVIF, WebP podle Imagicku a GD). Typ se pozná
 * z obsahu. Podle téhož seznamu se validuje nahrání, plní `accept` ve formulářích, nápověda i get_upload_formats.
 */
final class UploadFormats
{
	public const string Pdf = 'application/pdf';
	public const string Jpeg = 'image/jpeg';
	public const string Png = 'image/png';
	public const string Heic = 'image/heic';
	public const string Avif = 'image/avif';
	public const string Webp = 'image/webp';

	/** známé formáty: MIME => [popisek, přípony] (první přípona = přípona uloženého souboru) */
	public const array Known = [
		self::Pdf => ['PDF', ['pdf']],
		self::Jpeg => ['JPG', ['jpg', 'jpeg']],
		self::Png => ['PNG', ['png']],
		self::Heic => ['HEIC', ['heic', 'heif']],
		self::Avif => ['AVIF', ['avif']],
		self::Webp => ['WebP', ['webp']],
	];

	/** přílohy dokladů: ukládají se přímo, ostatní obrázky se převedou na JPEG (fotky účtenek) */
	private const array AttachmentNative = [self::Pdf, self::Jpeg, self::Png];

	/** logo: mPDF tiskne PNG a JPG, ostatní obrázky se převedou na PNG (zachová průhlednost) */
	private const array LogoNative = [self::Png, self::Jpeg];

	/** @var list<string>|null */
	private ?array $convertible = null;


	public function __construct(
		private readonly ImageConverter $converter,
	) {
	}


	/** @return list<UploadFormatDto> */
	public function attachments(): array
	{
		return $this->formats(self::AttachmentNative, self::Jpeg);
	}


	/** @return list<UploadFormatDto> */
	public function logo(): array
	{
		return $this->formats(self::LogoNative, self::Png);
	}


	/**
	 * Soubor v jednom z povolených formátů, případně převedený (obsah, MIME a název s novou příponou).
	 * @param list<UploadFormatDto> $formats
	 * @return array{content: string, mime: string, filename: string}|null null = typ není mezi povolenými
	 * @throws \RuntimeException převod selhal (poškozený obrázek)
	 */
	public function normalize(array $formats, string $content, string $filename): ?array
	{
		$mime = self::detect($content);
		$format = null;
		foreach ($formats as $candidate) {
			if ($candidate->mime === $mime) {
				$format = $candidate;
			}
		}
		if ($mime === null || $format === null) {
			return null;
		}
		if ($format->convertedTo === null) {
			return ['content' => $content, 'mime' => $mime, 'filename' => $filename];
		}
		/** @var 'image/jpeg'|'image/png' $target */
		$target = $format->convertedTo;
		$base = (string) preg_replace('~\.(' . implode('|', $format->extensions) . ')$~i', '', $filename);
		return [
			'content' => $this->converter->convert($content, $mime, $target),
			'mime' => $target,
			'filename' => $base . '.' . self::Known[$target][1][0],
		];
	}


	/** přípona uloženého souboru podle MIME */
	public static function extension(string $mime): string
	{
		return self::Known[$mime][1][0] ?? 'bin';
	}


	/**
	 * Hodnota atributu accept: přípony i MIME (prohlížeče na mobilech filtrují podle MIME, desktop podle přípon).
	 * @param list<UploadFormatDto> $formats
	 */
	public static function accept(array $formats): string
	{
		$values = [];
		foreach ($formats as $format) {
			foreach ($format->extensions as $extension) {
				$values[] = '.' . $extension;
			}
		}
		foreach ($formats as $format) {
			$values[] = $format->mime;
		}
		return implode(',', $values);
	}


	/**
	 * Popisky pro nápovědu a chyby: „PDF, JPG, PNG, HEIC“.
	 * @param list<UploadFormatDto> $formats
	 */
	public static function labels(array $formats): string
	{
		return implode(', ', array_map(static fn(UploadFormatDto $f): string => $f->label, $formats));
	}


	/** popisek formátu podle MIME (i nepovoleného), null = neznámý obsah */
	public static function label(?string $mime): ?string
	{
		return $mime === null ? null : (self::Known[$mime][0] ?? null);
	}


	/** typ podle prvních bajtů (přípona ani MIME z prohlížeče se neberou) */
	public static function detect(string $content): ?string
	{
		if (str_starts_with($content, '%PDF-')) {
			return self::Pdf;
		}
		if (str_starts_with($content, "\xFF\xD8\xFF")) {
			return self::Jpeg;
		}
		if (str_starts_with($content, "\x89PNG\r\n\x1A\n")) {
			return self::Png;
		}
		if (str_starts_with($content, 'RIFF') && substr($content, 8, 4) === 'WEBP') {
			return self::Webp;
		}
		// ISO BMFF (HEIF): box ftyp s hlavní značkou a seznamem kompatibilních značek
		if (substr($content, 4, 4) === 'ftyp') {
			$boxSize = (int) (unpack('N', substr($content, 0, 4) . "\0\0\0\0") ?: [1 => 0])[1];
			$brands = str_split(substr($content, 8, max(8, min($boxSize, 64)) - 8), 4);
			$major = $brands[0] ?? '';
			if (in_array($major, ['avif', 'avis'], true)) {
				return self::Avif;
			}
			if (in_array($major, ['heic', 'heix', 'hevc', 'hevx', 'heim', 'heis'], true)) {
				return self::Heic;
			}
			if (in_array($major, ['mif1', 'msf1'], true)) {
				return in_array('avif', $brands, true) ? self::Avif : self::Heic;
			}
		}
		return null;
	}


	/**
	 * @param list<string> $native
	 * @param 'image/jpeg'|'image/png' $target
	 * @return list<UploadFormatDto>
	 */
	private function formats(array $native, string $target): array
	{
		$formats = [];
		foreach ($native as $mime) {
			$formats[] = new UploadFormatDto($mime, self::Known[$mime][0], self::Known[$mime][1], null);
		}
		foreach (array_keys(self::Known) as $mime) {
			if (!in_array($mime, $native, true) && in_array($mime, $this->convertible(), true)) {
				$formats[] = new UploadFormatDto($mime, self::Known[$mime][0], self::Known[$mime][1], $target);
			}
		}
		return $formats;
	}


	/** @return list<string> */
	private function convertible(): array
	{
		return $this->convertible ??= $this->converter->supportedSources();
	}
}
