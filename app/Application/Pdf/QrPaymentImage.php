<?php

declare(strict_types=1);

namespace App\Application\Pdf;


interface QrPaymentImage
{
	/** PNG obrázek QR kódu (error correction M) */
	public function png(string $payload, int $size = 300): string;


	/** SVG pro web */
	public function svg(string $payload, int $size = 200): string;
}
