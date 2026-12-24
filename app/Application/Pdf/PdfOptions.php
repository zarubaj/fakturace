<?php

declare(strict_types=1);

namespace App\Application\Pdf;


final readonly class PdfOptions
{
	public function __construct(
		public string $title,
		/** metadata PDF: číslo dokladu a hash obsahu */
		public string $subject = '',
		public string $keywords = '',
		public string $author = '',
		/** vodoznak (např. „KONCEPT“ u náhledu draftu) */
		public ?string $watermark = null,
		public string $footerText = '',
		/** na šířku (přehledy, peněžní deník) */
		public bool $landscape = false,
	) {
	}
}
