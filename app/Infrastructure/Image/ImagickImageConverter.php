<?php

declare(strict_types=1);

namespace App\Infrastructure\Image;

use App\Application\Upload\ImageConverter;
use App\Application\Upload\UploadFormats;


/**
 * Převod přes rozšíření Imagick (ImageMagick): HEIC/HEIF (libheif), AVIF a WebP – co ImageMagick serveru umí,
 * zjistí Imagick::queryFormats(). Bez rozšíření nepodporuje nic. Fotka se otočí podle EXIF, metadata se odstraní
 * (poloha z telefonu), u JPEG se průhlednost vyplní bílou.
 */
final class ImagickImageConverter implements ImageConverter
{
	/** formát ImageMagicku => MIME */
	private const array Formats = ['HEIC' => UploadFormats::Heic, 'AVIF' => UploadFormats::Avif, 'WEBP' => UploadFormats::Webp];

	/** @var list<string>|null */
	private ?array $supported = null;


	public function supportedSources(): array
	{
		if ($this->supported === null) {
			$available = class_exists(\Imagick::class) ? \Imagick::queryFormats() : [];
			$this->supported = array_values(array_intersect_key(self::Formats, array_flip($available)));
		}
		return $this->supported;
	}


	public function convert(string $content, string $sourceMime, string $targetMime): string
	{
		if (!in_array($sourceMime, $this->supportedSources(), true)) {
			throw new \RuntimeException("Imagick neumí převést $sourceMime.");
		}
		try {
			self::limitResources();
			// rozměry z hlavičky (ping nedekóduje pixely) – obří obrázek se odmítne dřív, než zabere paměť
			$probe = new \Imagick;
			$probe->pingImageBlob($content);
			$probe->setIteratorIndex(0);
			self::assertSize($probe->getImageWidth(), $probe->getImageHeight());
			$probe->clear();
			$image = new \Imagick;
			$image->readImageBlob($content);
			$image->setIteratorIndex(0); // HEIC může obsahovat víc snímků (Live Photo, náhledy) – bere se hlavní
			$frame = $image->getImage();
			self::assertSize($frame->getImageWidth(), $frame->getImageHeight());
			$frame->autoOrient();
			if ($targetMime === UploadFormats::Jpeg) {
				$frame->setImageBackgroundColor('white');
				$frame = $frame->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
				$frame->setImageFormat('jpeg');
				$frame->setImageCompressionQuality(88);
			} else {
				$frame->setImageFormat('png');
			}
			$frame->stripImage();
			return $frame->getImageBlob();
		} catch (\ImagickException $e) {
			throw new \RuntimeException('Obrázek nejde převést: ' . $e->getMessage(), 0, $e);
		}
	}


	/** @throws \RuntimeException */
	public static function assertSize(int $width, int $height): void
	{
		if ($width < 1 || $height < 1 || $width > ImageConverter::MaxSide || $height > ImageConverter::MaxSide || $width * $height > ImageConverter::MaxPixels) {
			throw new \RuntimeException("Obrázek $width × $height px je příliš velký k převodu.");
		}
	}


	/**
	 * Limity ImageMagicku pro proces (jeho paměť se do memory_limit PHP nepočítá a max_execution_time ho nepřeruší);
	 * v Docker image navíc docker/imagemagick-policy.xml. Nad limit paměti jde pixel cache na disk, pak výjimka.
	 */
	private static function limitResources(): void
	{
		static $done = false;
		if ($done) {
			return;
		}
		\Imagick::setResourceLimit(\Imagick::RESOURCETYPE_MEMORY, 256 * 1024 * 1024);
		\Imagick::setResourceLimit(\Imagick::RESOURCETYPE_MAP, 512 * 1024 * 1024);
		\Imagick::setResourceLimit(\Imagick::RESOURCETYPE_DISK, 1024 * 1024 * 1024);
		\Imagick::setResourceLimit(\Imagick::RESOURCETYPE_AREA, ImageConverter::MaxPixels);
		\Imagick::setResourceLimit(\Imagick::RESOURCETYPE_TIME, 30);
		\Imagick::setResourceLimit(\Imagick::RESOURCETYPE_THREAD, 2);
		$done = true;
	}
}
