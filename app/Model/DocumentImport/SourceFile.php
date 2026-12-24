<?php

declare(strict_types=1);

namespace App\Model\DocumentImport;


/** Nahraný soubor (nebo soubor z archivu) k importu. */
final readonly class SourceFile
{
	public function __construct(
		public string $filename,
		public string $content,
	) {
	}
}
