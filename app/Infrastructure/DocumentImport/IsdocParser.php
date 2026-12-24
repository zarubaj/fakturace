<?php

declare(strict_types=1);

namespace App\Infrastructure\DocumentImport;

use App\Model\DocumentImport\DocumentParseError;
use App\Model\DocumentImport\DocumentSourceParser;
use App\Model\DocumentImport\ParsedDocument;
use App\Model\DocumentImport\ParsedDocumentKind;
use App\Model\DocumentImport\ParsedLine;
use App\Model\DocumentImport\ParsedParty;
use App\Model\DocumentImport\ParsedPayment;
use App\Model\DocumentImport\ParsedPaymentMeans;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;


/**
 * ISDOC – český formát elektronické faktury (ČSSI), verze 5.x i 6.x (jmenný prostor http://isdoc.cz/namespace/…).
 * Soubor .isdoc je XML s jedním dokladem, .isdocx je ZIP s ISDOC, manifestem a přílohami (PDF).
 *
 * Čte se jen obsah potřebný pro doklad: hlavička, strany, položky, součty a platební údaje. Doklady v cizí měně
 * (ForeignCurrencyCode) zatím parser odmítá – částky by byly v elementech *Curr.
 */
final class IsdocParser implements DocumentSourceParser
{
	public const string Format = 'isdoc';

	private const string NamespacePrefix = 'http://isdoc.cz/namespace/';

	/** ISDOC DocumentType → druh dokladu */
	private const array Kinds = [
		'1' => ParsedDocumentKind::Invoice,
		'2' => ParsedDocumentKind::CreditNote,
		'3' => ParsedDocumentKind::DebitNote,
		'4' => ParsedDocumentKind::Proforma,
		'5' => ParsedDocumentKind::TaxDocument,
		'6' => ParsedDocumentKind::TaxDocument,
		'7' => ParsedDocumentKind::Invoice,
	];

	/** PaymentMeansCode (UN/ECE 4461) → způsob úhrady */
	private const array PaymentMeans = [
		'10' => ParsedPaymentMeans::Cash,
		'31' => ParsedPaymentMeans::Transfer,
		'42' => ParsedPaymentMeans::Transfer,
		'48' => ParsedPaymentMeans::Card,
	];


	public function format(): string
	{
		return self::Format;
	}


	public function detect(string $content, string $filename): bool
	{
		$extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
		if ($extension === 'isdoc' || $extension === 'isdocx') {
			return true;
		}
		if (ZipReader::isZip($content)) {
			return false;
		}
		$head = substr($content, 0, 4096);
		return str_contains($head, self::NamespacePrefix) && preg_match('~<(\w+:)?Invoice[\s>]~', $head) === 1;
	}


	public function parse(string $content, string $filename): array
	{
		$xml = ZipReader::isZip($content) ? $this->mainDocument($content, $filename) : $content;
		return [$this->parseXml($xml)];
	}


	/** ISDOCX: hlavní dokument podle manifest.xml, jinak jediný soubor .isdoc v kořeni archivu */
	private function mainDocument(string $content, string $filename): string
	{
		$entries = [];
		foreach (ZipReader::entries($content, $filename) as $file) {
			$entries[$file->filename] = $file->content;
		}
		$main = null;
		if (isset($entries['manifest.xml']) && preg_match('~<(?:\w+:)?maindocument[^>]*\sfilename="([^"]+)"~i', $entries['manifest.xml'], $m)) {
			$main = html_entity_decode($m[1], ENT_XML1 | ENT_QUOTES);
		}
		if ($main === null || !isset($entries[$main])) {
			$candidates = array_values(array_filter(array_keys($entries), static fn(string $name) => str_ends_with(strtolower($name), '.isdoc')));
			$main = count($candidates) === 1 ? $candidates[0] : throw DocumentParseError::of('isdocx_no_document');
		}
		return $entries[$main];
	}


	private function parseXml(string $xml): ParsedDocument
	{
		// DTD (a s ní entity) ISDOC nepoužívá – odmítnutí brání XXE i „billion laughs“
		if (preg_match('~<!DOCTYPE~i', $xml)) {
			throw DocumentParseError::of('invalid_xml');
		}
		$dom = new \DOMDocument;
		$previous = libxml_use_internal_errors(true);
		try {
			$loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors($previous);
		}
		$root = $dom->documentElement;
		// i po načtení: UTF-16 (BOM) by regex nad bajty obešlo a interní entity by se rozvinuly
		if (!$loaded || $root === null || $dom->doctype !== null) {
			throw DocumentParseError::of('invalid_xml');
		}
		if ($root->localName !== 'Invoice' || !str_starts_with((string) $root->namespaceURI, self::NamespacePrefix)) {
			throw DocumentParseError::of('not_isdoc');
		}
		$x = new \DOMXPath($dom);
		$x->registerNamespace('i', (string) $root->namespaceURI);

		$local = strtoupper($this->text($x, 'i:LocalCurrencyCode', $root) ?? 'CZK');
		$foreign = strtoupper($this->text($x, 'i:ForeignCurrencyCode', $root) ?? '');
		if ($foreign !== '' && $foreign !== $local) {
			throw DocumentParseError::of('foreign_currency', ['currency' => $foreign]);
		}
		$number = $this->text($x, 'i:ID', $root) ?? throw DocumentParseError::of('missing', ['element' => 'ID']);
		$issueDate = $this->date($x, 'i:IssueDate', $root) ?? throw DocumentParseError::of('missing', ['element' => 'IssueDate']);

		$lines = [];
		foreach ($this->elements($x, 'i:InvoiceLines/i:InvoiceLine', $root) as $index => $line) {
			$lines[] = $this->line($x, $line, $index + 1);
		}

		$totals = 'i:LegalMonetaryTotal/';
		$subtotal = $this->amount($x, $totals . 'i:TaxExclusiveAmount', $root) ?? throw DocumentParseError::of('missing', ['element' => 'TaxExclusiveAmount']);
		$taxInclusive = $this->amount($x, $totals . 'i:TaxInclusiveAmount', $root) ?? $subtotal;
		$vatTotal = $this->amount($x, 'i:TaxTotal/i:TaxAmount', $root) ?? $taxInclusive->minus($subtotal);
		$rounding = $this->amount($x, $totals . 'i:PayableRoundingAmount', $root) ?? BigDecimal::zero();
		$deposits = ($this->amount($x, $totals . 'i:AlreadyClaimedTaxInclusiveAmount', $root) ?? BigDecimal::zero())
			->plus($this->amount($x, $totals . 'i:PaidDepositsAmount', $root) ?? BigDecimal::zero());
		$payable = $this->amount($x, $totals . 'i:PayableAmount', $root) ?? $taxInclusive->plus($rounding)->minus($deposits);

		return new ParsedDocument(
			format: self::Format,
			kind: self::Kinds[$this->text($x, 'i:DocumentType', $root) ?? '1'] ?? ParsedDocumentKind::Other,
			number: $number,
			issueDate: $issueDate,
			taxableSupplyDate: $this->date($x, 'i:TaxPointDate', $root),
			currency: $local,
			vatApplicable: strtolower($this->text($x, 'i:VATApplicable', $root) ?? 'false') === 'true',
			supplier: $this->party($x, 'i:AccountingSupplierParty/i:Party', $root),
			customer: $this->party($x, 'i:AccountingCustomerParty/i:Party', $root),
			lines: $lines,
			subtotal: $subtotal,
			vatTotal: $vatTotal,
			rounding: $rounding,
			deposits: $deposits,
			payable: $payable,
			payment: $this->payment($x, $root),
			note: $this->text($x, 'i:Note', $root) ?? '',
			externalId: $this->text($x, 'i:UUID', $root),
		);
	}


	private function line(\DOMXPath $x, \DOMElement $line, int $position): ParsedLine
	{
		$quantityNode = $this->first($x, 'i:InvoicedQuantity', $line);
		$quantity = $this->amount($x, 'i:InvoicedQuantity', $line) ?? BigDecimal::one();
		$lineTotal = $this->amount($x, 'i:LineExtensionAmount', $line)
			?? throw DocumentParseError::of('line_missing', ['line' => $position, 'element' => 'LineExtensionAmount']);
		$unitPrice = $this->amount($x, 'i:UnitPrice', $line)
			?? ($quantity->isZero() ? $lineTotal : $lineTotal->dividedBy($quantity, 2, RoundingMode::HalfUp));
		$name = $this->text($x, 'i:Item/i:Description', $line) ?? $this->text($x, 'i:Note', $line) ?? '';
		return new ParsedLine(
			name: $name,
			quantity: $quantity,
			unit: $quantityNode instanceof \DOMElement ? trim($quantityNode->getAttribute('unitCode')) : '',
			unitPrice: $unitPrice,
			lineTotal: $lineTotal,
			vatRate: $this->amount($x, 'i:ClassifiedTaxCategory/i:Percent', $line),
			vatAmount: $this->amount($x, 'i:LineExtensionTaxAmount', $line) ?? BigDecimal::zero(),
		);
	}


	private function party(\DOMXPath $x, string $path, \DOMElement $root): ParsedParty
	{
		$party = $this->first($x, $path, $root);
		if (!$party instanceof \DOMElement) {
			return new ParsedParty('');
		}
		$ico = preg_replace('~\s+~', '', $this->text($x, 'i:PartyIdentification/i:ID', $party) ?? '');
		$dic = null;
		foreach ($this->elements($x, 'i:PartyTaxScheme', $party) as $scheme) {
			$id = $this->text($x, 'i:CompanyID', $scheme);
			if ($id !== null && ($dic === null || strtoupper($this->text($x, 'i:TaxScheme', $scheme) ?? '') === 'VAT')) {
				$dic = strtoupper((string) preg_replace('~\s+~', '', $id));
			}
		}
		$address = 'i:PostalAddress/';
		$street = trim(($this->text($x, $address . 'i:StreetName', $party) ?? '') . ' ' . ($this->text($x, $address . 'i:BuildingNumber', $party) ?? ''));
		return new ParsedParty(
			name: $this->text($x, 'i:PartyName/i:Name', $party) ?? '',
			ico: $ico !== null && preg_match('~^\d{1,8}$~D', $ico) ? str_pad($ico, 8, '0', STR_PAD_LEFT) : null,
			dic: $dic !== null && strlen($dic) <= 14 ? $dic : null,
			street: $street,
			city: $this->text($x, $address . 'i:CityName', $party) ?? '',
			zip: $this->text($x, $address . 'i:PostalZone', $party) ?? '',
			country: strtoupper($this->text($x, $address . 'i:Country/i:IdentificationCode', $party) ?? 'CZ'),
			email: $this->text($x, 'i:Contact/i:ElectronicMail', $party),
			phone: $this->text($x, 'i:Contact/i:Telephone', $party),
		);
	}


	private function payment(\DOMXPath $x, \DOMElement $root): ParsedPayment
	{
		$payment = $this->first($x, 'i:PaymentMeans/i:Payment', $root);
		if (!$payment instanceof \DOMElement) {
			return new ParsedPayment;
		}
		$code = $this->text($x, 'i:PaymentMeansCode', $payment);
		$d = 'i:Details/';
		return new ParsedPayment(
			means: $code === null ? null : (self::PaymentMeans[$code] ?? ParsedPaymentMeans::Other),
			dueDate: $this->date($x, $d . 'i:PaymentDueDate', $payment),
			accountNumber: $this->text($x, $d . 'i:ID', $payment),
			bankCode: $this->text($x, $d . 'i:BankCode', $payment),
			iban: ($iban = $this->text($x, $d . 'i:IBAN', $payment)) === null ? null : strtoupper((string) preg_replace('~\s+~', '', $iban)),
			bic: $this->text($x, $d . 'i:BIC', $payment),
			variableSymbol: $this->text($x, $d . 'i:VariableSymbol', $payment),
			constantSymbol: $this->text($x, $d . 'i:ConstantSymbol', $payment),
			specificSymbol: $this->text($x, $d . 'i:SpecificSymbol', $payment),
		);
	}


	private function first(\DOMXPath $x, string $path, \DOMNode $context): ?\DOMElement
	{
		return $this->elements($x, $path, $context)[0] ?? null;
	}


	/** @return list<\DOMElement> */
	private function elements(\DOMXPath $x, string $path, \DOMNode $context): array
	{
		$nodes = $x->query($path, $context);
		$result = [];
		foreach ($nodes === false ? [] : $nodes as $node) {
			if ($node instanceof \DOMElement) {
				$result[] = $node;
			}
		}
		return $result;
	}


	/** text prvního uzlu; prázdný = null */
	private function text(\DOMXPath $x, string $path, \DOMNode $context): ?string
	{
		$node = $this->first($x, $path, $context);
		$value = $node === null ? '' : trim((string) preg_replace('~[ \t]+~', ' ', $node->textContent));
		return $value === '' ? null : $value;
	}


	private function amount(\DOMXPath $x, string $path, \DOMNode $context): ?BigDecimal
	{
		$value = $this->text($x, $path, $context);
		if ($value === null) {
			return null;
		}
		try {
			return BigDecimal::of(str_replace([' ', "\u{a0}"], '', $value));
		} catch (MathException) {
			throw DocumentParseError::of('invalid_number', ['element' => self::element($path), 'value' => $value]);
		}
	}


	private function date(\DOMXPath $x, string $path, \DOMNode $context): ?\DateTimeImmutable
	{
		$value = $this->text($x, $path, $context);
		if ($value === null) {
			return null;
		}
		$date = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($value, 0, 10));
		if ($date === false || $date->format('Y-m-d') !== substr($value, 0, 10)) {
			throw DocumentParseError::of('invalid_date', ['element' => self::element($path), 'value' => $value]);
		}
		return $date;
	}


	private static function element(string $path): string
	{
		return str_replace('i:', '', basename($path));
	}
}
