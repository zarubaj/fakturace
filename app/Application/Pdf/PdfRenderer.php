<?php

declare(strict_types=1);

namespace App\Application\Pdf;


/** HTML + CSS → binární PDF (implementace MpdfRenderer; Gotenberg lze doplnit bez změny volajících). */
interface PdfRenderer
{
	public function render(string $html, PdfOptions $options): string;
}
