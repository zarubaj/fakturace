<?php

/**
 * Formáty nahrávaných souborů podle schopností serveru (UploadFormats + ImageConverter): bez převodníku jen
 * PDF/JPG/PNG (logo PNG/JPG), s převodníkem i HEIC/AVIF/WebP s cílovým formátem; detekce typu z obsahu
 * (HEIF značky, AVIF jako mif1 s kompatibilní značkou avif), accept a popisky pro formuláře, převod s novou příponou.
 */

declare(strict_types=1);

use App\Application\Upload\ImageConverter;
use App\Application\Upload\UploadFormatDto;
use App\Application\Upload\UploadFormats;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$converter = static fn(array $supported): ImageConverter => new class ($supported) implements ImageConverter {
	/** @var list<array{string, string}> */
	public array $calls = [];


	/** @param list<string> $supported */
	public function __construct(
		private readonly array $supported,
	) {
	}


	public function supportedSources(): array
	{
		return $this->supported;
	}


	public function convert(string $content, string $sourceMime, string $targetMime): string
	{
		$this->calls[] = [$sourceMime, $targetMime];
		return str_contains($content, 'poškozený') ? throw new RuntimeException('nejde') : 'převedeno:' . $targetMime;
	}
};
$mimes = static fn(array $formats): array => array_map(static fn(UploadFormatDto $f): string => $f->mime, $formats);

// detekce z obsahu
$heic = (string) file_get_contents(__DIR__ . '/../Fixtures/images/sample.heic');
Assert::same('application/pdf', UploadFormats::detect('%PDF-1.7'));
Assert::same('image/jpeg', UploadFormats::detect("\xFF\xD8\xFF\xE0"));
Assert::same('image/png', UploadFormats::detect("\x89PNG\r\n\x1A\n...."));
Assert::same('image/webp', UploadFormats::detect("RIFF\x24\x00\x00\x00WEBPVP8 "));
Assert::same('image/heic', UploadFormats::detect($heic));
Assert::same('image/heic', UploadFormats::detect("\x00\x00\x00\x18ftypmif1\x00\x00\x00\x00mif1heic"));
Assert::same('image/avif', UploadFormats::detect("\x00\x00\x00\x1Cftypavif\x00\x00\x00\x00avifmif1miaf"));
Assert::same('image/avif', UploadFormats::detect("\x00\x00\x00\x1Cftypmif1\x00\x00\x00\x00mif1avifmiaf"));
Assert::null(UploadFormats::detect("\x00\x00\x00\x18ftypisom\x00\x00\x00\x00isommp41")); // video MP4
Assert::null(UploadFormats::detect('GIF89a'));
Assert::null(UploadFormats::detect(''));

// server bez převodníku: jen formáty, které aplikace ukládá přímo
$plain = new UploadFormats($converter([]));
Assert::same(['application/pdf', 'image/jpeg', 'image/png'], $mimes($plain->attachments()));
Assert::same(['image/png', 'image/jpeg'], $mimes($plain->logo()));
Assert::same('PDF, JPG, PNG', UploadFormats::labels($plain->attachments()));
Assert::same('.pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png', UploadFormats::accept($plain->attachments()));
Assert::null($plain->normalize($plain->attachments(), $heic, 'IMG_0001.HEIC'));
Assert::same(['content' => '%PDF-1.7', 'mime' => 'application/pdf', 'filename' => 'scan.pdf'], $plain->normalize($plain->attachments(), '%PDF-1.7', 'scan.pdf'));

// s převodníkem (pořadí formátů pevné, neznámé MIME od převodníku se ignorují)
$fake = $converter(['image/webp', 'image/heic', 'image/tiff']);
$full = new UploadFormats($fake);
$attachments = $full->attachments();
Assert::same(['application/pdf', 'image/jpeg', 'image/png', 'image/heic', 'image/webp'], $mimes($attachments));
Assert::same([null, null, null, 'image/jpeg', 'image/jpeg'], array_map(static fn($f) => $f->convertedTo, $attachments));
Assert::same(['heic', 'heif'], $attachments[3]->extensions);
Assert::same('PDF, JPG, PNG, HEIC, WebP', UploadFormats::labels($attachments));
Assert::contains('.heif', UploadFormats::accept($attachments));
Assert::same(['image/png', 'image/jpeg', 'image/heic', 'image/webp'], $mimes($full->logo()));
Assert::same('image/png', $full->logo()[2]->convertedTo);

// převod: obsah, MIME a název s příponou cílového formátu
Assert::same(['content' => 'převedeno:image/jpeg', 'mime' => 'image/jpeg', 'filename' => 'IMG_0001.jpg'], $full->normalize($attachments, $heic, 'IMG_0001.HEIC'));
Assert::same('logo.png', $full->normalize($full->logo(), $heic, 'logo.heif')['filename'] ?? null);
Assert::same('foto.jpg', $full->normalize($attachments, "RIFF\x24\x00\x00\x00WEBPVP8 ", 'foto')['filename'] ?? null);
Assert::same([['image/heic', 'image/jpeg'], ['image/heic', 'image/png'], ['image/webp', 'image/jpeg']], $fake->calls);
Assert::null($full->normalize($attachments, "\x00\x00\x00\x1Cftypavif\x00\x00\x00\x00avifmif1miaf", 'x.avif')); // AVIF převodník neumí
Assert::exception(fn() => $full->normalize($attachments, "RIFF\x00\x00\x00\x00WEBPpoškozený", 'x.webp'), RuntimeException::class);

Assert::same('jpg', UploadFormats::extension('image/jpeg'));
Assert::same('HEIC', UploadFormats::label('image/heic'));
Assert::null(UploadFormats::label(null));
