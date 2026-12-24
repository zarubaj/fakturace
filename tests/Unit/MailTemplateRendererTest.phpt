<?php

/** Zástupné symboly v šablonách e-mailů: náhrada, escapování v HTML, tabulka položek, odvození textu z HTML, neznámý symbol. */

declare(strict_types=1);

use App\Application\Invoice\InvoiceDto;
use App\Application\Invoice\InvoiceItemDto;
use App\Application\Invoice\PartyDto;
use App\Application\Invoice\PaymentDto;
use App\Application\Invoice\SupplierDto;
use App\Application\Mail\MailTemplateRenderer;
use App\Application\Shared\ValidationFailed;
use App\Model\Mail\MailTemplateContent;
use App\Model\Mail\MailTemplateDefaults;
use App\Model\Mail\MailTemplateType;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$invoice = new InvoiceDto(
	id: 1, companyId: 1, type: 'invoice', status: 'issued', paymentStatus: 'partially_paid', overdue: true,
	number: '2611000007', variableSymbol: '2611000007', constantSymbol: null, specificSymbol: null, contactId: null, numberSeriesId: 1,
	issueDate: '2026-02-01', taxableSupplyDate: '2026-02-01', dueDate: '2026-02-15', periodFrom: null, periodTo: null, currency: 'CZK', exchangeRate: '1', language: 'cs',
	paymentMethodId: 1, paymentMethodCode: 'transfer', paymentMethodLabel: 'Převodem', showBankDetails: true, showQr: true, bankAccountId: 1,
	rounding: 'none', vatMode: 'none', subtotal: '12600.00', vatTotal: '0.00', roundingAdjustment: '0.00', total: '12600.00', nativeTotal: '12600.00',
	paidAmount: '2600.00', remainingAmount: '10000.00',
	supplier: new SupplierDto(new PartyDto('Jan <Test>', '12345678', null, 'Dlouhá 1', 'Praha', '11000', 'CZ', 'jan@example.invalid'), '', false, '+420 777', '670100-2212345678', '6210', 'CZ1062106701002212345678', null),
	customer: new PartyDto('Odběratel & syn', null, null, '', '', '', 'CZ', null),
	noteBefore: '', noteFooter: '', internalNote: '', tags: [], categoryId: null, categoryName: null, contentHash: null, pdfFileId: null, pdfTemplateVersion: 'v1',
	issuedAt: '2026-02-01T10:00:00+01:00', cancelledAt: null, cancelledReason: null, createdAt: '2026-02-01T10:00:00+01:00', updatedAt: '2026-02-01T10:00:00+01:00',
	importId: null, importFormat: null, sourceFilename: null, sentAt: null, lockedAt: null, locked: false,
	items: [new InvoiceItemDto(1, 'Vývoj <b>', '10', 'h', '1200.00', null, '12000.00', null, '12000.00'), new InvoiceItemDto(2, 'Server', '1', '-', '600.00', null, '600.00', null, '600.00')],
	payments: [new PaymentDto(1, '2026-02-20', '2600.00', 'CZK', '2600.00', null, null, null, '', false)],
);
// QR obrázek bez knihovny – obsah PNG nahrazuje řetězec s payloadem
$renderer = new MailTemplateRenderer(new class implements App\Application\Pdf\QrPaymentImage {
	public function png(string $payload, int $size = 300): string
	{
		return "PNG:$payload";
	}


	public function svg(string $payload, int $size = 200): string
	{
		return '<svg/>';
	}
});
$today = new DateTimeImmutable('2026-03-01');

$content = new MailTemplateContent(
	'Faktura {{invoice.number}} – {{ supplier.name }}',
	'<p>{{customer.name}}: {{invoice.total}}, zbývá {{invoice.remaining}}, splatnost {{invoice.due_date}} ({{invoice.days_overdue}} dní), účet {{invoice.bank_account}}, úhrada {{invoice.paid_date}}</p>{{items}}<a href="https://x.example">Web</a>',
	null,
);
$rendered = $renderer->render($content, $invoice, $today, 'https://web.example');
// částky mají nezlomitelné mezery – pro porovnání sjednotit
$nbsp = static fn(string $s): string => str_replace("\u{00A0}", ' ', $s);
$rendered = new App\Application\Mail\RenderedMailDto($nbsp($rendered->subject), $nbsp($rendered->bodyHtml), $nbsp($rendered->bodyText));
Assert::same('Faktura 2611000007 – Jan <Test>', $rendered->subject);
Assert::contains('Odběratel &amp; syn: 12 600,00 Kč, zbývá 10 000,00 Kč, splatnost 15. 2. 2026 (14 dní), účet 670100-2212345678/6210, úhrada 20. 2. 2026', $rendered->bodyHtml);
Assert::match('~<td style="[^"]*">Vývoj &lt;b&gt;</td>~', $rendered->bodyHtml);
Assert::contains('12 000,00 Kč', $rendered->bodyHtml);
Assert::contains('Celkem</td>', $rendered->bodyHtml); // součet pod položkami
// text odvozený z HTML: bez tagů, odkaz s URL, položky jako odrážky, bez escapování
Assert::contains('Odběratel & syn: 12 600,00 Kč', $rendered->bodyText);
Assert::contains('Web (https://x.example)', $rendered->bodyText);
Assert::contains('- Vývoj <b>, 10 h, 12 000,00 Kč', $rendered->bodyText);
Assert::contains('Celkem: 12 600,00 Kč', $rendered->bodyText);
Assert::notContains('<p>', $rendered->bodyText);

// vlastní textová verze má přednost; neznámé symboly
$own = new MailTemplateContent('x', '<p>y</p>', 'Text {{invoice.number}}');
Assert::same('Text 2611000007', $renderer->render($own, $invoice, $today)->bodyText);
Assert::same(['invoice.foo', 'bar'], MailTemplateRenderer::unknownPlaceholders('{{invoice.foo}} {{invoice.number}}', '{{bar}} {{invoice.foo}}'));
Assert::exception(
	fn() => MailTemplateRenderer::assertValid(new MailTemplateContent('{{nope}}', '', null)),
	ValidationFailed::class,
);

// výchozí šablony jsou platné a vykreslí se
foreach (MailTemplateType::cases() as $type) {
	$default = MailTemplateDefaults::content($type);
	MailTemplateRenderer::assertValid($default);
	$out = $renderer->render($default, $invoice, $today);
	Assert::contains('2611000007', $out->subject);
	Assert::notContains('{{', $out->bodyHtml);
	Assert::notContains('{{', $out->bodyText);
}
Assert::false(MailTemplateDefaults::content(MailTemplateType::InvoiceCancelled)->attachPdf);
// výchozí textové verze jsou napsané zvlášť a obsahují číslo faktury
foreach (MailTemplateType::cases() as $type) {
	Assert::notNull(MailTemplateDefaults::content($type)->bodyText);
	Assert::contains('2611000007', $renderer->render(MailTemplateDefaults::content($type), $invoice, $today)->bodyText);
}

// QR platba: {{qr}} → <img src="cid:qr-platba"> + vložený obrázek; v náhledu data URI; bez IBAN nic
$withQr = $renderer->render(new MailTemplateContent('x', '<p>Zaplaťte:</p>{{qr}}', null), $invoice, $today);
Assert::contains('<img src="cid:qr-platba"', $withQr->bodyHtml);
Assert::same(['qr-platba'], array_keys($withQr->inlineImages));
Assert::contains('SPD*1.0*ACC:CZ1062106701002212345678', $withQr->inlineImages['qr-platba']);
Assert::contains('src="data:image/png;base64,', $withQr->bodyHtmlInline());
Assert::same('qr-platba', $withQr->inlineAttachments()[0]->contentId);
Assert::contains('QR platba: SPD*1.0*ACC:', $withQr->bodyText);
Assert::notContains('cid:', json_encode($withQr->toArray()));
$noIban = new InvoiceDto(...array_replace(get_object_vars($invoice), ['supplier' => new SupplierDto($invoice->supplier->party, '', false, null, null, null, null, null)]));
$withoutQr = $renderer->render(new MailTemplateContent('x', '<p>Zaplaťte:</p>{{qr}}', null), $noIban, $today);
Assert::same([], $withoutQr->inlineImages);
Assert::notContains('<img', $withoutQr->bodyHtml);
// už vykreslené HTML z dialogu (data URI nebo cid) → obrázek se připojí znovu; bez IBAN se obrázek odstraní
$fromDialog = new MailTemplateContent('x', $withQr->bodyHtmlInline(), null);
$again = $renderer->render($fromDialog, $invoice, $today);
Assert::same(['qr-platba'], array_keys($again->inlineImages));
Assert::contains('src="cid:qr-platba"', $again->bodyHtml);
Assert::notContains('data:image', $again->bodyHtml);
Assert::notContains('<img', $renderer->render($fromDialog, $noIban, $today)->bodyHtml);
// výchozí šablona vystavení má QR blok
Assert::count(1, $renderer->render(MailTemplateDefaults::content(MailTemplateType::InvoiceIssued), $invoice, $today)->inlineImages);

// odvození textu z HTML samostatně
Assert::same("Ahoj\n\n- a\n- b", MailTemplateRenderer::htmlToText('<p>Ahoj</p><ul><li>a</li><li>b</li></ul>'));
