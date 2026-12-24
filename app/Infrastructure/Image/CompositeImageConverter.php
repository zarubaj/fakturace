<?php

declare(strict_types=1);

namespace App\Infrastructure\Image;

use App\Application\Upload\ImageConverter;


/** Více převodníků v pořadí přednosti (Imagick, pak GD): formát převede první, který ho umí. */
final class CompositeImageConverter implements ImageConverter
{
	/** @param list<ImageConverter> $converters */
	public function __construct(
		private readonly array $converters,
	) {
	}


	public function supportedSources(): array
	{
		$supported = [];
		foreach ($this->converters as $converter) {
			$supported = [...$supported, ...$converter->supportedSources()];
		}
		return array_values(array_unique($supported));
	}


	public function convert(string $content, string $sourceMime, string $targetMime): string
	{
		foreach ($this->converters as $converter) {
			if (in_array($sourceMime, $converter->supportedSources(), true)) {
				return $converter->convert($content, $sourceMime, $targetMime);
			}
		}
		throw new \RuntimeException("Server neumí převést $sourceMime.");
	}
}
