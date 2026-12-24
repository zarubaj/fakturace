<?php

declare(strict_types=1);

namespace App\Model\File;


enum FileKind: string
{
	case InvoicePdf = 'invoice_pdf';
	case Logo = 'logo';
	case Attachment = 'attachment';
	/** původní soubor importovaného dokladu (ISDOC …) */
	case ImportSource = 'import_source';
}
