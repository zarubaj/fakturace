<?php

declare(strict_types=1);

namespace App\Application\Pdf;


final readonly class PdfFile
{
	public function __construct(
		public string $filename,
		public string $content,
		public bool $preview,
	) {
	}
}
