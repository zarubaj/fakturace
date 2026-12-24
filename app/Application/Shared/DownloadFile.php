<?php

declare(strict_types=1);

namespace App\Application\Shared;


/** Soubor ke stažení (např. původní soubor importovaného dokladu) – adaptéry ho vrací jako přílohu. */
final readonly class DownloadFile
{
	public function __construct(
		public string $filename,
		public string $mimeType,
		public string $content,
	) {
	}
}
