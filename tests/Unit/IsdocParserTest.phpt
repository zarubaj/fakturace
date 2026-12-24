<?php

/**
 * Parser ISDOC: hlavička (číslo, druh dokladu, data, měna), strany (IČO, DIČ, adresa, kontakt), položky, součty
 * se zaokrouhlením, platební údaje; ISDOCX (hlavní dokument podle manifestu), ZIP s více doklady přes registr
 * (PDF a systémové soubory se přeskočí), autodetekce a chyby (nevalidní XML, DTD, cizí měna, chybějící údaj).
 * Fixtures jsou vymyšlené (žádná reálná data).
 */

declare(strict_types=1);

use App\Application\DocumentImport\DocumentSourceReader;
use App\Infrastructure\DocumentImport\IsdocParser;
use App\Infrastructure\DocumentImport\ZipSourceArchive;
use App\Model\DocumentImport\DocumentParseError;
use App\Model\DocumentImport\ParsedDocumentKind;
use App\Model\DocumentImport\ParsedPaymentMeans;
use App\Model\DocumentImport\SourceFile;
use App\Model\Shared\DomainError;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$dir = __DIR__ . '/../Fixtures/isdoc/';
$parser = new IsdocParser;
$a = (string) file_get_contents($dir . '2511000041.isdoc');

Assert::same('isdoc', $parser->format());
Assert::true($parser->detect($a, '2511000041.isdoc'));
Assert::true($parser->detect($a, 'bez-pripony')); // podle jmenného prostoru
Assert::true($parser->detect('PK', 'faktura.isdocx'));
Assert::false($parser->detect('<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"/>', 'ubl.xml'));
Assert::false($parser->detect((string) file_get_contents($dir . 'export.zip'), 'export.zip'));

$docs = $parser->parse($a, '2511000041.isdoc');
Assert::count(1, $docs);
$d = $docs[0];
Assert::same(['isdoc', ParsedDocumentKind::Invoice, '2511000041', '5e1f0a3c-41aa-4c8e-9d2e-000000000041'], [$d->format, $d->kind, $d->number, $d->externalId]);
Assert::same(['2025-11-03', '2025-11-03', 'CZK', false], [$d->issueDate->format('Y-m-d'), $d->taxableSupplyDate?->format('Y-m-d'), $d->currency, $d->vatApplicable]);
Assert::same('Fakturujeme Vám vývoj e-shopu podle objednávky č. 17.', $d->note);
Assert::same(['Jana Testovací', '12345678', null, 'Dlouhá 1', 'Praha', '11000', 'CZ', 'jana@example.invalid', '+420 600 000 000'], array_values((array) $d->supplier));
Assert::same(['ACME s.r.o.', '27082440', 'CZ27082440', 'Na Příkopě 1', 'Praha 1', '110 00', 'CZ', 'fakturace@acme.example', null], array_values((array) $d->customer));
Assert::count(2, $d->lines);
$l = $d->lines[0];
Assert::same(['Vývoj e-shopu', '12', 'h', '1500.00', '18000.00', '0', '0'], [$l->name, (string) $l->quantity, $l->unit, (string) $l->unitPrice, (string) $l->lineTotal, (string) $l->vatRate, (string) $l->vatAmount]);
Assert::same(['18450.50', '0', '0', '0', '18450.50'], [(string) $d->subtotal, (string) $d->vatTotal, (string) $d->rounding, (string) $d->deposits, (string) $d->payable]);
$p = $d->payment;
Assert::same([ParsedPaymentMeans::Transfer, '2025-11-17', '670100-2212345678', '6210', 'CZ6562100000006701002212345678', 'BREXCZPP', '2511000041', '0308', null],
	[$p->means, $p->dueDate?->format('Y-m-d'), $p->accountNumber, $p->bankCode, $p->iban, $p->bic, $p->variableSymbol, $p->constantSymbol, $p->specificSymbol]);

// hotovost se zaokrouhlením, odběratel bez DIČ; bez IČO
$b = $parser->parse((string) file_get_contents($dir . '2511000042.isdoc'), 'b.isdoc')[0];
Assert::same([ParsedPaymentMeans::Cash, '0.25', '2251.00', '2.5'], [$b->payment->means, (string) $b->rounding, (string) $b->payable, (string) $b->lines[0]->quantity]);
$c = $parser->parse((string) file_get_contents($dir . 'FV-2024-0107.isdoc'), 'c.isdoc')[0];
Assert::same(['Jan Novák', null], [$c->customer->name, $c->customer->ico]);
Assert::same(ParsedDocumentKind::CreditNote, $parser->parse((string) file_get_contents($dir . 'dobropis-2511000043.isdoc'), 'd.isdoc')[0]->kind);

// ISDOCX: hlavní dokument podle manifestu
$x = $parser->parse((string) file_get_contents($dir . '2511000041.isdocx'), '2511000041.isdocx');
Assert::same('2511000041', $x[0]->number);

// chyby
$error = static function (string $xml) use ($parser): string {
	$e = Assert::exception(static fn() => $parser->parse($xml, 'x.isdoc'), DocumentParseError::class);
	\assert($e instanceof DomainError);
	return $e->errorCode . json_encode($e->params);
};
Assert::same('import.parse.invalid_xml[]', $error('<Invoice'));
Assert::same('import.parse.invalid_xml[]', $error('<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "aaa">]><Invoice xmlns="http://isdoc.cz/namespace/2013">&a;</Invoice>'));
// DOCTYPE v UTF-16 (regex nad bajty ho nenajde) – odmítne kontrola po načtení
Assert::same('import.parse.invalid_xml[]', $error("\xFF\xFE" . mb_convert_encoding('<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE x [<!ENTITY a "aaa">]><Invoice xmlns="http://isdoc.cz/namespace/2013"><ID>&a;</ID></Invoice>', 'UTF-16LE', 'UTF-8')));
Assert::same('import.parse.not_isdoc[]', $error('<Invoice xmlns="urn:example"/>'));
Assert::same('import.parse.foreign_currency{"currency":"EUR"}', $error(str_replace('<CurrRate>', '<ForeignCurrencyCode>EUR</ForeignCurrencyCode><CurrRate>', $a)));
Assert::same('import.parse.missing{"element":"IssueDate"}', $error(str_replace(['<IssueDate>2025-11-03</IssueDate>'], '', $a)));
Assert::same('import.parse.invalid_date{"element":"PaymentDueDate","value":"2025-13-40"}', $error(str_replace('2025-11-17', '2025-13-40', $a)));
Assert::same('import.parse.invalid_number{"element":"PayableAmount","value":"18 450,50"}', $error(str_replace('<PayableAmount>18450.50', '<PayableAmount>18 450,50', $a)));

// registr: ZIP s více doklady, PDF a __MACOSX se přeskočí; nerozpoznaný soubor = chyba u souboru
$reader = new DocumentSourceReader([$parser], [new ZipSourceArchive]);
Assert::same(['isdoc'], $reader->formats());
$read = $reader->read([
	new SourceFile('export.zip', (string) file_get_contents($dir . 'export.zip')),
	new SourceFile('poznamka.txt', 'nic'),
	new SourceFile('2511000041.isdocx', (string) file_get_contents($dir . '2511000041.isdocx')),
]);
Assert::same(
	['export.zip/faktury/2511000041.isdoc', 'export.zip/faktury/2511000042.isdoc', 'export.zip/faktury/FV-2024-0107.isdoc', 'poznamka.txt', '2511000041.isdocx'],
	array_map(static fn($r) => $r->filename, $read),
);
Assert::same(['2511000041', '2511000042', 'FV-2024-0107', null, '2511000041'], array_map(static fn($r) => $r->document?->number, $read));
Assert::same(['import.format_not_detected', ['formats' => 'ISDOC']], [$read[3]->errorCode, $read[3]->errorParams]);
Assert::same($a, $read[0]->content);
Assert::exception(static fn() => $reader->read([], 'csv'), DomainError::class);

// ZIP bez dokladů (jen PDF)
$zipPath = (string) tempnam(sys_get_temp_dir(), 'zip');
$zip = new ZipArchive;
$zip->open($zipPath, ZipArchive::OVERWRITE);
$zip->addFromString('faktura.pdf', '%PDF-1.4');
$zip->close();
$empty = $reader->read([new SourceFile('pdf.zip', (string) file_get_contents($zipPath))]);
unlink($zipPath);
Assert::same(['pdf.zip', 'import.archive_empty'], [$empty[0]->filename, $empty[0]->errorCode]);
