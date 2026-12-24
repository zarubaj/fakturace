<?php

/** Název souboru PDF z čísla dokladu: importovaná čísla s lomítky, uvozovkami, diakritikou a CRLF → bezpečné znaky. */

declare(strict_types=1);

use App\Application\Pdf\InvoicePdfService;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

Assert::same('2611000001', InvoicePdfService::safeName('2611000001', '1'));
Assert::same('FV-2024-0107', InvoicePdfService::safeName('FV-2024-0107', '1'));
Assert::same('FV-2024-07', InvoicePdfService::safeName('FV/2024/07', '1'));
Assert::same('a-b-c', InvoicePdfService::safeName("a\"b\r\nc", '1'));
Assert::same('Faktura-c.-1', InvoicePdfService::safeName('Faktura č. 1', '1'));
Assert::same('42', InvoicePdfService::safeName('../', '42'));
Assert::same(100, strlen(InvoicePdfService::safeName(str_repeat('x', 300), '1')));
