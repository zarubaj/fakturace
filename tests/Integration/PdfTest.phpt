<?php

/**
 * PDF: náležitosti faktury neplátce (text přes pdftotext), QR s SPAYD (částka, IBAN, VS), archivace, regenerace
 * chybějícího souboru (pdf:regenerate --missing) se shodným textem, náhled konceptu s vodoznakem.
 */

declare(strict_types=1);

use App\Application\Invoice\InvoiceDto;
use App\Application\Pdf\GetInvoicePdfQuery;
use App\Application\Pdf\RegenerateDocumentPdfHandler;
use App\Application\Pdf\SpaydBuilder;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$ctx = $s->newTenant('Jana Dodavatelová');
$contact = $s->contact($ctx, 'Odběratel PDF s.r.o.');
$invoice = $s->issued($ctx, ['contactId' => $contact, 'customer' => null, 'items' => [
	['name' => 'Programování', 'quantity' => '10.5', 'unit' => 'h', 'unitPrice' => '1200'],
	['name' => 'Hosting', 'quantity' => '1', 'unit' => 'měs.', 'unitPrice' => '199.90'],
]]);
$pdf = $s->get(GetInvoicePdfQuery::class)->handle($ctx, $invoice->id);
Assert::false($pdf->preview);
Assert::same('faktura-2611000001.pdf', $pdf->filename);

$text = static function (string $content): string {
	$file = tempnam(sys_get_temp_dir(), 'pdf');
	file_put_contents($file, $content);
	$out = (string) shell_exec('pdftotext -layout ' . escapeshellarg($file) . ' -');
	unlink($file);
	return (string) preg_replace('~[ \x{00A0}]+~u', ' ', $out);
};
$t = $text($pdf->content);
foreach (['Faktura 2611000001', 'Jana Dodavatelová', 'IČO: 12345678', 'Fyzická osoba zapsaná v živnostenském rejstříku', 'Neplátce DPH',
	'Odběratel PDF s.r.o.', 'Programování', '10,5 h', '1 měs.', 'Celkem k úhradě 12 799,90 Kč', '670100-2212345678/6210', 'Variabilní symbol 2611000001'] as $needle) {
	Assert::contains($needle, $t);
}
// QR kód je v PDF jako obrázek; SPAYD odpovídá částce, IBAN a VS
Assert::contains('/Subtype /Image', $pdf->content);
$spayd = SpaydBuilder::forInvoice($invoice);
Assert::same('SPD*1.0*ACC:CZ1062106701002212345678*AM:12799.90*CC:CZK*DT:20260315*MSG:2611000001*X-VS:2611000001', $spayd);

// opakované stažení vrací uložený soubor
Assert::same($pdf->content, $s->get(GetInvoicePdfQuery::class)->handle($ctx, $invoice->id)->content);

// ztráta souboru → pdf:regenerate --missing ho vytvoří znovu se shodným textem
$storage = __DIR__ . '/../temp/' . (getenv(Tester\Environment::VariableThread) ?: '0') . '/storage';
$path = $storage . "/{$ctx->accountId}/{$ctx->companyId()}/invoices/2026/faktura-2611000001.pdf";
Assert::true(is_file($path));
unlink($path);
$done = $s->get(RegenerateDocumentPdfHandler::class)->handle(onlyMissing: true);
Assert::contains($invoice->id, $done);
Assert::true(is_file($path));
Assert::same($t, $text((string) file_get_contents($path)));

// náhled konceptu: vodoznak KONCEPT, neukládá se
$draft = $s->draft($ctx);
$preview = $s->get(GetInvoicePdfQuery::class)->handle($ctx, $draft->id);
Assert::true($preview->preview);
Assert::contains('Faktura koncept', $text($preview->content));
// vodoznak je otočený text s průhledností (pdftotext ho vrací po písmenech) – v PDF je průhledná grafická vrstva
Assert::contains('/ca 0.12', $preview->content);
Assert::notContains('/ca 0.12', $pdf->content);
Assert::type(InvoiceDto::class, $invoice);
