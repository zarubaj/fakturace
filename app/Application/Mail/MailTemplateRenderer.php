<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Invoice\InvoiceDto;
use App\Application\Pdf\QrPaymentImage;
use App\Application\Pdf\SpaydBuilder;
use App\Application\Shared\ValidationFailed;
use App\Model\Mail\MailTemplateContent;
use Brick\Money\Money;


/**
 * Zástupné symboly {{klíč}} v šablonách e-mailů: pevný seznam (Placeholders), hodnoty z InvoiceDto formátované
 * česky. V HTML se hodnoty escapují, v textu ne; {{items}} je tabulka / odrážky, {{qr}} obrázek QR platby vložený
 * do e-mailu jako cid: příloha (multipart/related – Gmail i Outlook ho zobrazí, data: URI blokují; bez URL).
 * Neznámý symbol je chyba validace šablony. Žádná logika (podmínky, cykly) – pro ni by se přešlo na Latte sandbox.
 */
final class MailTemplateRenderer
{
	/** @var list<string> */
	public const array Placeholders = [
		'invoice.number', 'invoice.variable_symbol', 'invoice.issue_date', 'invoice.due_date', 'invoice.paid_date',
		'invoice.total', 'invoice.subtotal', 'invoice.vat_total', 'invoice.paid_amount', 'invoice.remaining', 'invoice.days_overdue', 'invoice.cancelled_reason',
		'invoice.bank_account', 'invoice.iban', 'customer.name',
		'supplier.name', 'supplier.email', 'supplier.phone', 'supplier.web', 'items', 'qr',
		// výzvy k úhradě: druh dokladu, období plnění, číslo výzvy, co přijde po úhradě (u výzvy jsou invoice.* údaje výzvy)
		'document.type_label', 'document.period', 'document.period_note', 'proforma.number', 'proforma.after_payment',
		// opravný daňový doklad: DUZP opravy, číslo opravované faktury, důvod
		'invoice.taxable_supply_date', 'correction.original_number', 'correction.reason',
	];

	/** Content-ID vloženého obrázku QR platby */
	public const string QrContentId = 'qr-platba';

	private const string Pattern = '~\{\{\s*([a-z_.]+)\s*\}\}~';
	private const int QrSize = 320;


	public function __construct(
		private readonly QrPaymentImage $qr,
	) {
	}


	/**
	 * @return list<string> neznámé symboly v předmětu a tělech
	 */
	public static function unknownPlaceholders(string ...$texts): array
	{
		$unknown = [];
		foreach ($texts as $text) {
			preg_match_all(self::Pattern, $text, $m);
			foreach ($m[1] as $key) {
				if (!in_array($key, self::Placeholders, true) && !in_array($key, $unknown, true)) {
					$unknown[] = $key;
				}
			}
		}
		return $unknown;
	}


	/** @throws ValidationFailed neznámý zástupný symbol */
	public static function assertValid(MailTemplateContent $content): void
	{
		$unknown = self::unknownPlaceholders($content->subject, $content->bodyHtml, $content->bodyText ?? '');
		if ($unknown !== []) {
			throw ValidationFailed::field('bodyHtml', 'mail.template.unknown_placeholder', ['placeholder' => implode(', ', $unknown)]);
		}
	}


	public function render(MailTemplateContent $content, InvoiceDto $invoice, \DateTimeImmutable $today, ?string $supplierWeb = null): RenderedMailDto
	{
		$values = self::values($invoice, $today, $supplierWeb);
		$spayd = SpaydBuilder::forInvoice($invoice);
		// už vykreslené HTML (dialog odeslání vrací text s obrázkem jako data URI nebo cid:) → zpět na cid odkaz
		$bodyHtml = self::normalizeQrImage($content->bodyHtml);
		$usesQr = $spayd !== null && (preg_match('~\{\{\s*qr\s*\}\}~', $bodyHtml) === 1 || str_contains($bodyHtml, 'cid:' . self::QrContentId));
		$qrHtml = $usesQr
			? '<img src="cid:' . self::QrContentId . '" alt="QR platba" width="160" height="160" style="display:block;width:160px;height:160px;border:1px solid #e4e4e7;border-radius:8px;background:#ffffff">'
			: '';
		$subject = trim(self::replace($content->subject, $values, html: false, items: '', qr: ''));
		$subject = (string) preg_replace('~\s+~', ' ', $subject);
		if (!$usesQr) {
			$bodyHtml = (string) preg_replace('~<img\b[^>]*cid:' . self::QrContentId . '[^>]*>~i', '', $bodyHtml); // doklad bez QR
		}
		$html = self::document(self::replace($bodyHtml, $values, html: true, items: self::itemsHtml($invoice), qr: $qrHtml));
		$textSource = $content->bodyText === null || trim($content->bodyText) === '' ? self::htmlToText($bodyHtml) : $content->bodyText;
		$text = self::replace($textSource, $values, html: false, items: self::itemsText($invoice), qr: $spayd === null ? '' : 'QR platba: ' . $spayd);
		$images = $usesQr ? [self::QrContentId => $this->qr->png((string) $spayd, self::QrSize)] : [];
		return new RenderedMailDto($subject, $html, $text, $images);
	}


	/**
	 * @return array<string, string>
	 */
	public static function values(InvoiceDto $invoice, \DateTimeImmutable $today, ?string $supplierWeb): array
	{
		$payments = $invoice->payments;
		$lastPayment = $payments === [] ? null : $payments[array_key_last($payments)]->paidOn;
		$due = new \DateTimeImmutable($invoice->dueDate);
		$overdue = $invoice->overdue ? (int) $due->diff($today)->days : 0;
		$bank = $invoice->supplier;
		$period = $invoice->periodFrom !== null && $invoice->periodTo !== null ? self::date($invoice->periodFrom) . ' – ' . self::date($invoice->periodTo) : '';
		return [
			'invoice.number' => $invoice->number ?? '',
			'invoice.variable_symbol' => $invoice->variableSymbol ?? '',
			'invoice.issue_date' => self::date($invoice->issueDate),
			'invoice.due_date' => self::date($invoice->dueDate),
			'invoice.taxable_supply_date' => $invoice->taxableSupplyDate === null ? '' : self::date($invoice->taxableSupplyDate),
			'invoice.paid_date' => $lastPayment === null ? '' : self::date($lastPayment),
			'invoice.total' => self::money($invoice->total, $invoice->currency),
			'invoice.subtotal' => self::money($invoice->subtotal, $invoice->currency),
			'invoice.vat_total' => self::money($invoice->vatTotal, $invoice->currency),
			'invoice.paid_amount' => self::money($invoice->paidAmount, $invoice->currency),
			'invoice.remaining' => self::money($invoice->remainingAmount, $invoice->currency),
			'invoice.days_overdue' => (string) $overdue,
			'invoice.cancelled_reason' => $invoice->cancelledReason ?? '',
			'invoice.bank_account' => $bank->bankAccountNumber === null ? '' : $bank->bankAccountNumber . '/' . $bank->bankCode,
			'invoice.iban' => $bank->iban ?? '',
			'customer.name' => $invoice->customer->name,
			'supplier.name' => $bank->party->name,
			'supplier.email' => $bank->party->email ?? '',
			'supplier.phone' => $bank->phone ?? '',
			'supplier.web' => $supplierWeb ?? '',
			'document.type_label' => $invoice->isCorrection() ? 'Opravný daňový doklad' : ($invoice->isProforma() ? 'Výzva k úhradě' : ($bank->vatPayer ? 'Faktura – daňový doklad' : 'Faktura')),
			'document.period' => $period,
			'document.period_note' => $period === '' ? '' : ' za období ' . $period,
			'proforma.number' => $invoice->isProforma() ? ($invoice->number ?? '') : ($invoice->isFromProforma() ? (string) $invoice->relatedDocumentNumber : ''),
			'correction.original_number' => $invoice->isCorrection() ? (string) $invoice->relatedDocumentNumber : '',
			'correction.reason' => $invoice->isCorrection() ? ($invoice->correctionReason ?? '') : '',
			'proforma.after_payment' => $bank->vatPayer ? 'Po připsání platby vám zašleme fakturu – daňový doklad.' : 'Po připsání platby vám zašleme fakturu.',
		];
	}


	/** @param array<string, string> $values */
	private static function replace(string $template, array $values, bool $html, string $items, string $qr): string
	{
		return (string) preg_replace_callback(self::Pattern, static function (array $m) use ($values, $html, $items, $qr): string {
			if ($m[1] === 'items') {
				return $items;
			}
			if ($m[1] === 'qr') {
				return $qr;
			}
			$value = $values[$m[1]] ?? '';
			return $html ? htmlspecialchars($value, ENT_QUOTES | ENT_HTML5) : $value;
		}, $template);
	}


	/** tabulka položek s inline styly (e-mailoví klienti) – název, množství s jednotkou, částka, součet */
	private static function itemsHtml(InvoiceDto $invoice): string
	{
		if ($invoice->items === []) {
			return '';
		}
		$cell = 'padding:8px 10px;font-size:14px;font-family:Arial,Helvetica,sans-serif;border-bottom:1px solid #e4e4e7;';
		$rows = '';
		foreach ($invoice->items as $item) {
			$rows .= sprintf(
				'<tr><td style="%s">%s</td><td style="%stext-align:right;white-space:nowrap;color:#71717a">%s %s</td><td style="%stext-align:right;white-space:nowrap">%s</td></tr>',
				$cell,
				htmlspecialchars($item->name, ENT_QUOTES | ENT_HTML5),
				$cell,
				htmlspecialchars($item->quantity, ENT_QUOTES | ENT_HTML5),
				htmlspecialchars($item->unit === '-' ? '' : $item->unit, ENT_QUOTES | ENT_HTML5),
				$cell,
				htmlspecialchars(self::money($item->lineTotal, $invoice->currency), ENT_QUOTES | ENT_HTML5),
			);
		}
		$total = htmlspecialchars(self::money($invoice->total, $invoice->currency), ENT_QUOTES | ENT_HTML5);
		return '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;border-top:1px solid #e4e4e7">'
			. $rows
			. '<tr><td colspan="2" style="padding:10px;text-align:right;font-size:14px;font-family:Arial,Helvetica,sans-serif;color:#71717a">Celkem</td>'
			. '<td style="padding:10px;text-align:right;font-size:16px;font-weight:bold;font-family:Arial,Helvetica,sans-serif;white-space:nowrap">' . $total . '</td></tr>'
			. '</table>';
	}


	private static function itemsText(InvoiceDto $invoice): string
	{
		$lines = [];
		foreach ($invoice->items as $item) {
			$lines[] = sprintf('- %s, %s %s, %s', $item->name, $item->quantity, $item->unit === '-' ? '' : $item->unit, self::money($item->lineTotal, $invoice->currency));
		}
		if ($lines !== []) {
			$lines[] = 'Celkem: ' . self::money($invoice->total, $invoice->currency);
		}
		return implode("\n", $lines);
	}


	/** Obrázek QR platby (alt="QR platba") s data URI nebo libovolným cid zpět na src="cid:qr-platba". */
	public static function normalizeQrImage(string $html): string
	{
		return (string) preg_replace_callback('~<img\b[^>]*>~i', static function (array $m): string {
			if (!preg_match('~\balt="QR platba"~', $m[0])) {
				return $m[0];
			}
			return (string) preg_replace('~\bsrc="(?:data:image/png;base64,[A-Za-z0-9+/=]*|cid:[^"]*)"~', 'src="cid:' . self::QrContentId . '"', $m[0]);
		}, $html);
	}


	/** Fragment šablony → celý HTML dokument e-mailu (šablona z editoru nemá <html>/<body>); hotový dokument se nemění. */
	public static function document(string $html): string
	{
		if (preg_match('~<(html|body)[\s>]~i', $html)) {
			return $html;
		}
		return '<!DOCTYPE html><html lang="cs"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>'
			. '<body style="margin:0;padding:0;background:#f4f4f5">' . $html . '</body></html>';
	}


	/** HTML → prostý text: odstavce a <br> na řádky, odkazy jako „text (url)“, ostatní tagy pryč. */
	public static function htmlToText(string $html): string
	{
		$text = (string) preg_replace('~<a\b[^>]*href="([^"]*)"[^>]*>(.*?)</a>~is', '$2 ($1)', $html);
		$text = (string) preg_replace('~<br\s*/?>~i', "\n", $text);
		$text = (string) preg_replace('~</(p|div|tr|h[1-6])>~i', "\n\n", $text);
		$text = (string) preg_replace('~</li>~i', "\n", $text);
		$text = (string) preg_replace('~</t[dh]>~i', "\t", $text);
		$text = (string) preg_replace('~<li\b[^>]*>~i', '- ', $text);
		$text = strip_tags($text);
		$text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$text = (string) preg_replace('~[ \t]{2,}~', ' ', $text);
		$text = (string) preg_replace('~^[ \t]+|[ \t]+$~m', '', $text);
		$text = (string) preg_replace('~\n{3,}~', "\n\n", $text);
		return trim($text);
	}


	private static function date(string $iso): string
	{
		$date = \DateTimeImmutable::createFromFormat('!Y-m-d', $iso);
		return $date === false ? $iso : $date->format('j. n. Y');
	}


	private static function money(string $amount, string $currency): string
	{
		$money = Money::of($amount, $currency);
		$formatted = number_format($money->getAmount()->toFloat(), 2, ',', "\u{00A0}");
		return $currency === 'CZK' ? $formatted . "\u{00A0}Kč" : $formatted . "\u{00A0}" . $currency;
	}
}
