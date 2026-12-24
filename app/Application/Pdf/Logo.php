<?php

declare(strict_types=1);

namespace App\Application\Pdf;


/** Logo firmy do hlavičky PDF (šablona v3; bez loga zůstane místo prázdné) – snapshot dokladu, u konceptu logo firmy. */
final readonly class Logo
{
	public function __construct(
		public string $content,
		public string $mime,
		/** rámeček v mm, do kterého se logo vejde (LogoSize) */
		public int $maxWidth,
		public int $maxHeight,
	) {
	}
}
