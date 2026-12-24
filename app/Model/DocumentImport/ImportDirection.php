<?php

declare(strict_types=1);

namespace App\Model\DocumentImport;


/**
 * Směr importu: vydané faktury firmy (dodavatel = firma), nebo přijaté faktury (odběratel = firma) – ty se založí
 * jako zaevidované přijaté doklady (ReceivedImportService).
 */
enum ImportDirection: string
{
	case Issued = 'issued';
	case Received = 'received';
}
