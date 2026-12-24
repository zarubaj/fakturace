<?php

/**
 * Vydané doklady s DPH: režim podle stavu k DUZP (ne k datu vystavení), sazby položek
 * platné k DUZP (výchozí základní, mimo DPH, neplatná sazba), výchozí DUZP s obdobím plnění, DUZP po vystavení
 * odmítnuto, cizí měna – DPH v Kč kurzem dokladu, režimy EU / mimo EU / přenesení / osvobození a jejich náležitosti,
 * identifikovaná osoba, snapshot stavu a hash, úprava DUZP přes hranici registrace, REST.
 */

declare(strict_types=1);

use App\Application\Invoice\GetInvoiceQuery;
use App\Application\Invoice\IssueInvoiceHandler;
use App\Application\Invoice\UpdateInvoiceHandler;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\DomainError;
use App\Tests\Toolkit\HttpCall;
use App\Tests\Toolkit\OAuthHelper;
use Tester\Assert;

$s = require __DIR__ . '/bootstrap.php';
$s->clock()->set('2026-03-10 10:00:00');
$ctx = $s->newTenant('Petra Plátcová');
$s->vatPayerSince($ctx, '2026-03-01');
$issue = $s->get(IssueInvoiceHandler::class);
$get = $s->get(GetInvoiceQuery::class);
$items = [
	['name' => 'Vývoj', 'quantity' => '10', 'unit' => 'h', 'unitPrice' => '1000.00'],
	['name' => 'Kniha', 'quantity' => '1', 'unitPrice' => '500.00', 'vatRate' => '12'],
	['name' => 'Poštovné', 'quantity' => '1', 'unitPrice' => '99.00', 'vatRate' => 'none'],
];
$fieldError = static fn(Closure $fn): array => array_map(static fn($e) => [$e->field, $e->code], Assert::exception($fn, ValidationFailed::class)->errors);

// plátce: výchozí režim with_vat, nezadaná sazba = 21 %, 12 %, mimo DPH
$invoice = $s->issued($ctx, ['items' => $items]);
Assert::same(['with_vat', '2026-03-10', 'payer', true, 'CZ8001011234'], [$invoice->vatMode, $invoice->taxableSupplyDate, $invoice->supplier->vatStatus, $invoice->supplier->vatPayer, $invoice->supplier->party->dic]);
Assert::same(['21', '12', null], array_map(static fn($i) => $i->vatRate === null ? null : rtrim(rtrim($i->vatRate, '0'), '.'), $invoice->items));
Assert::same(['10599.00', '2160.00', '12759.00'], [$invoice->subtotal, $invoice->vatTotal, $invoice->total]);
Assert::same([['21', '10000.00', '2100.00'], ['12', '500.00', '60.00']], array_map(static fn($v) => [$v->vatRate, $v->base, $v->vat], $invoice->vatSummary));
Assert::null($invoice->vatTotalNative);
Assert::true($get->verifyIntegrity($ctx, $invoice->id));

// DUZP před registrací (vystaveno až po ní) → doklad neplátce, sazby se ignorují
$before = $s->issued($ctx, ['items' => $items, 'taxableSupplyDate' => '2026-02-27']);
Assert::same(['none', '0.00', '10599.00', 'none', false], [$before->vatMode, $before->vatTotal, $before->total, $before->supplier->vatStatus, $before->supplier->vatPayer]);
Assert::same([null, null, null], array_map(static fn($i) => $i->vatRate, $before->items));
Assert::same([], $before->vatSummary);

// DUZP po vystavení, sazba neplatná k DUZP
Assert::same([['taxableSupplyDate', 'invoice.issue.supply_after_issue']], $fieldError(fn() => $s->draft($ctx, ['taxableSupplyDate' => '2026-03-11'])));
Assert::same([['items.0.vatRate', 'vat.rate_invalid_at_date']], $fieldError(fn() => $s->draft($ctx, ['items' => [['name' => 'X', 'unitPrice' => '1', 'vatRate' => '15']]])));

// období plnění u plátce: DUZP = konec období, nejpozději datum vystavení
Assert::same('2026-03-05', $s->draft($ctx, ['periodFrom' => '2026-03-01', 'periodTo' => '2026-03-05'])->taxableSupplyDate);
Assert::same('2026-03-10', $s->draft($ctx, ['periodFrom' => '2026-03-01', 'periodTo' => '2026-03-31'])->taxableSupplyDate);

// cizí měna: DPH i v Kč kurzem dokladu (fixtura EUR 25)
$eur = $s->issued($ctx, ['currency' => 'EUR', 'items' => [['name' => 'Konzultace', 'unitPrice' => '333.33']]]);
Assert::same(['333.33', '70.00', '403.33', '1750.00'], [$eur->subtotal, $eur->vatTotal, $eur->total, $eur->vatTotalNative]);
Assert::same([['8333.25', '1750.00']], array_map(static fn($v) => [$v->baseNative, $v->vatNative], $eur->vatSummary));
Assert::true($get->verifyIntegrity($ctx, $eur->id));

// odběratel z EU s DIČ → daň odvede zákazník; mimo EU → mimo předmět daně
$de = $s->issued($ctx, ['customer' => ['name' => 'Kunde GmbH', 'city' => 'Berlin', 'country' => 'DE', 'dic' => 'DE123456789']]);
Assert::same(['eu_reverse_charge', '0.00', '10000.00'], [$de->vatMode, $de->vatTotal, $de->total]);
$us = $s->issued($ctx, ['customer' => ['name' => 'Client Inc.', 'city' => 'Austin', 'country' => 'US']]);
Assert::same(['outside_scope', '0.00'], [$us->vatMode, $us->vatTotal]);
// náležitosti režimů
Assert::exception(fn() => $s->issued($ctx, ['vatMode' => 'eu_reverse_charge']), DomainError::class, 'invoice.issue.vat_customer_dic');
Assert::exception(fn() => $s->issued($ctx, ['vatMode' => 'eu_reverse_charge', 'customer' => ['name' => 'Tuzemec', 'dic' => 'CZ12345679']]), DomainError::class, 'invoice.issue.vat_customer_eu_dic');
Assert::exception(fn() => $s->issued($ctx, ['vatMode' => 'reverse_charge']), DomainError::class, 'invoice.issue.vat_customer_dic');
$rc = $s->issued($ctx, ['vatMode' => 'reverse_charge', 'customer' => ['name' => 'Stavby s.r.o.', 'city' => 'Brno', 'dic' => 'CZ12345679']]);
Assert::same(['reverse_charge', '0.00'], [$rc->vatMode, $rc->vatTotal]);
Assert::exception(fn() => $s->issued($ctx, ['vatMode' => 'exempt']), DomainError::class, 'invoice.issue.vat_exemption_reason');
$exempt = $s->issued($ctx, ['vatMode' => 'exempt', 'exemptionReason' => 'Osvobozeno podle § 57 zákona o DPH']);
Assert::same(['exempt', 'Osvobozeno podle § 57 zákona o DPH', '0.00'], [$exempt->vatMode, $exempt->exemptionReason, $exempt->vatTotal]);
// režim, který stav nedovolí, se nahradí výchozím (neplátce smí jen none)
Assert::same('none', $s->draft($ctx, ['vatMode' => 'with_vat', 'taxableSupplyDate' => '2026-02-20'])->vatMode);

// úprava vystaveného neodeslaného dokladu: DUZP přes hranici registrace přepne režim a snapshot
$moved = $s->get(UpdateInvoiceHandler::class)->handle($ctx, $invoice->id, ['taxableSupplyDate' => '2026-02-28', 'items' => $items, 'customer' => ['name' => 'Odběratel s.r.o.', 'city' => 'Brno'], 'issueDate' => '2026-03-10']);
Assert::same(['none', '0.00', 'none', false], [$moved->vatMode, $moved->vatTotal, $moved->supplier->vatStatus, $moved->supplier->vatPayer]);
Assert::true($get->verifyIntegrity($ctx, $moved->id));

// identifikovaná osoba: tuzemsko bez DPH, do EU daň odvede zákazník, režim with_vat nedovolen
$io = $s->newTenant('Ivo Identifikovaný');
$s->get(App\Application\Vat\SaveVatRegistrationHandler::class)->handle($io, null, ['status' => 'identified', 'validFrom' => '2026-01-01', 'dic' => 'CZ8001011234']);
$domestic = $s->issued($io);
Assert::same(['none', 'identified', false], [$domestic->vatMode, $domestic->supplier->vatStatus, $domestic->supplier->vatPayer]);
$euIo = $s->issued($io, ['customer' => ['name' => 'Kunde GmbH', 'city' => 'Wien', 'country' => 'AT', 'dic' => 'ATU12345678']]);
Assert::same(['eu_reverse_charge', 'CZ8001011234'], [$euIo->vatMode, $euIo->supplier->party->dic]);
Assert::same('none', $s->draft($io, ['vatMode' => 'with_vat'])->vatMode);

// neplátce beze změny: none, žádná DPH
$none = $s->newTenant('Nina Neplátcová');
Assert::same(['none', '0.00', 'none'], [($n = $s->issued($none))->vatMode, $n->vatTotal, $n->supplier->vatStatus]);
// neplátce fakturuje do EU odběrateli s DIČ: upozornění na registraci identifikované osoby (IO a tuzemsko ne)
$euNone = $s->issued($none, ['customer' => ['name' => 'Kunde GmbH', 'city' => 'Berlin', 'country' => 'DE', 'dic' => 'DE123456789']]);
Assert::same([true, false, false, false], [$euNone->identificationRequired, $n->identificationRequired, $euIo->identificationRequired, $de->identificationRequired]);

// náhled součtů bez uložení: stejný výpočet a režim jako koncept, nic se neuloží
$previewInput = ['customer' => ['name' => 'Odběratel s.r.o.', 'city' => 'Brno'], 'issueDate' => '2026-03-10',
	'items' => [['name' => 'Vývoj', 'quantity' => '3', 'unitPrice' => '1000'], ['name' => 'Kniha', 'unitPrice' => '99.90', 'vatRate' => '12']]];
$preview = $s->get(App\Application\Invoice\PreviewInvoiceTotalsQuery::class);
$before = $s->get(App\Application\Invoice\ListInvoicesQuery::class)->handle($ctx)->total;
$totals = $preview->handle($ctx, $previewInput);
$saved = $s->draft($ctx, $previewInput);
Assert::same(['payer', 'with_vat', $saved->subtotal, $saved->vatTotal, $saved->total, count($saved->vatSummary)],
	[$totals->vatStatus, $totals->vatMode, $totals->subtotal, $totals->vatTotal, $totals->total, count($totals->vatSummary)]);
Assert::same('3741.89', $totals->total); // 3 000 + 630 + 99,90 + 11,99
Assert::same($before + 1, $s->get(App\Application\Invoice\ListInvoicesQuery::class)->handle($ctx)->total); // jen uložený koncept
Assert::same(['none', 'none', '3099.90'], [($p = $preview->handle($none, $previewInput))->vatStatus, $p->vatMode, $p->total]);
Assert::exception(fn() => $preview->handle($ctx, ['items' => [['name' => 'X', 'unitPrice' => '1', 'vatRate' => '15']]] + $previewInput), App\Application\Shared\ValidationFailed::class); // sazba neplatná k DUZP

// filtr seznamu podle režimu DPH
$byMode = static fn(string $mode) => array_map(static fn($i) => $i->id, $s->get(App\Application\Invoice\ListInvoicesQuery::class)->handle($ctx, ['vatMode' => $mode, 'limit' => 100])->items);
Assert::contains($de->id, $byMode('eu_reverse_charge'));
Assert::notContains($de->id, $byMode('with_vat'));
Assert::contains($us->id, $byMode('outside_scope'));
Assert::notContains($us->id, $byMode('with_vat'));

// REST: vatMode, sazby, DUZP a rekapitulace
$http = new HttpCall($s->container);
$token = (new OAuthHelper($s, $http))->clientCredentialsToken($ctx);
$c = $ctx->companyId();
$created = $http->rest('POST', "/companies/$c/invoices", $token, [
	'customer' => ['name' => 'API s.r.o.', 'city' => 'Praha'], 'taxableSupplyDate' => '2026-03-09',
	'items' => [['name' => 'Licence', 'unitPrice' => '100.00', 'vatRate' => '12']],
]);
Assert::same(201, $created['status'], $created['body']);
Assert::same(['with_vat', '2026-03-09', '12.00', '112.00'], [$created['json']['vatMode'], $created['json']['taxableSupplyDate'], $created['json']['vatTotal'], $created['json']['total']]);
Assert::same([['vatRate' => '12', 'base' => '100.00', 'vat' => '12.00', 'baseNative' => null, 'vatNative' => null]], $created['json']['vatSummary']);
Assert::same(422, $http->rest('POST', "/companies/$c/invoices", $token, ['customer' => ['name' => 'X'], 'items' => [['name' => 'X', 'unitPrice' => '1', 'vatRate' => '15']]])['status']);
$restPreview = $http->rest('POST', "/companies/$c/invoices/preview", $token, $previewInput);
Assert::same([200, '3741.89', 'payer'], [$restPreview['status'], $restPreview['json']['total'] ?? null, $restPreview['json']['vatStatus'] ?? null], $restPreview['body']);
Assert::same(200, $http->rest('GET', "/companies/$c/invoices?vatMode=eu_reverse_charge", $token)['status']);

// PDF v2: daňový doklad plátce, rekapitulace (i v Kč), texty režimů; neplátce a IO v tuzemsku jako dřív
$pdf = static function (App\Application\Shared\TenantContext $ctx, int $id) use ($s): string {
	$file = tempnam(sys_get_temp_dir(), 'pdf');
	file_put_contents($file, $s->get(App\Application\Pdf\GetInvoicePdfQuery::class)->handle($ctx, $id)->content);
	$text = (string) preg_replace('~[ \x{00A0}]+~u', ' ', (string) shell_exec('pdftotext -layout ' . escapeshellarg($file) . ' -'));
	unlink($file);
	return $text;
};
$payerDoc = $s->issued($ctx, ['items' => $items]); // $invoice byl přesunut před registraci
$text = $pdf($ctx, $payerDoc->id);
foreach (["Faktura – daňový doklad {$payerDoc->number}", 'DIČ: CZ8001011234', 'DUZP', 'Celkem bez DPH', 'DPH celkem', '21 %', '12 %', 'mimo DPH', '12 759,00'] as $needle) {
	Assert::contains($needle, $text);
}
Assert::notContains('Neplátce DPH', $text);
Assert::contains('Rekapitulace v Kč (kurz 25 Kč/EUR', $pdf($ctx, $eur->id));
Assert::contains('Daň odvede zákazník. VAT reverse charge.', $pdf($ctx, $de->id));
Assert::contains('Plnění není předmětem daně v tuzemsku.', $pdf($ctx, $us->id));
Assert::contains('Osvobozeno od daně – Osvobozeno podle § 57 zákona o DPH', $pdf($ctx, $exempt->id));
$nonPayer = $pdf($none, $n->id);
Assert::contains('Neplátce DPH', $nonPayer);
Assert::notContains('DUZP', $nonPayer);
$ioText = $pdf($io, $domestic->id);
Assert::contains('Neplátce DPH', $ioText);
Assert::notContains('DIČ: CZ8001011234', $ioText); // IO v tuzemsku DIČ netiskne
Assert::contains('DIČ: CZ8001011234', $pdf($io, $euIo->id));
Assert::same('v3', $payerDoc->pdfTemplateVersion);
