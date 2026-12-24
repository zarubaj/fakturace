<?php

declare(strict_types=1);

namespace App\Application\Upload;

use App\Application\Shared\Dto;
use App\Application\Shared\ListOf;


final readonly class UploadFormatDto extends Dto
{
	/** @param list<string> $extensions */
	public function __construct(
		/** MIME typ podle obsahu souboru (přípona ani typ z prohlížeče se neberou) */
		public string $mime,
		/** zobrazovaný název, např. HEIC */
		public string $label,
		#[ListOf('string')]
		public array $extensions,
		/** MIME, na který se soubor při nahrání převede; null = ukládá se beze změny */
		public ?string $convertedTo,
	) {
	}
}
