<?php

declare(strict_types=1);

namespace App\Application\Pdf;

use App\Application\Invoice\InvoiceDto;


/** HTML faktury pro PDF ze šablony dané verze (app/Presentation/Pdf/<verze>/invoice.latte). */
interface InvoiceHtmlRenderer
{
	public function render(InvoiceDto $invoice, ?string $qrPng, string $templateVersion, bool $draft, ?Logo $logo = null): string;
}
