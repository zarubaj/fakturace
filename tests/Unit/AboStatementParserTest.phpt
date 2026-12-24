<?php

/**
 * Parser výpisu ABO / GPC: hlavička (účet, zůstatky, období, číslo výpisu), pohyby (znaménko podle kódu účtování
 * včetně storna, protiúčet s kódem banky z pole KS, symboly, diakritika z Windows-1250), zpráva 078,
 * vstup v UTF-8, autodetekce a chyby formátu s číslem řádku. Fixture je vymyšlená (žádná reálná data).
 */

declare(strict_types=1);

use App\Application\Bank\BankStatementReader;
use App\Infrastructure\BankStatement\AboStatementParser;
use App\Model\Bank\AccountNumber;
use App\Model\Bank\StatementParseError;
use App\Model\Shared\DomainError;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$parser = new AboStatementParser;
$content = (string) file_get_contents(__DIR__ . '/../Fixtures/bank/abo-mbank.gpc');

Assert::same('abo', $parser->format());
Assert::true($parser->detect($content, 'vypis.gpc'));
Assert::false($parser->detect("Datum;Částka;VS\n", 'vypis.csv'));

$statements = $parser->parse($content);
Assert::count(1, $statements);
$s = $statements[0];
Assert::same('abo', $s->format);
Assert::same('670100-2212345678', (string) $s->account);
Assert::same('JANA TESTOVACÍ', $s->accountName);
Assert::same('3', $s->statementNumber);
Assert::same('2026-03-01', $s->periodFrom?->format('Y-m-d'));
Assert::same('2026-03-31', $s->periodTo?->format('Y-m-d'));
Assert::same('50000.00', (string) $s->openingBalance);
Assert::same('78049.50', (string) $s->closingBalance);
Assert::null($s->currency); // mBank: v poli měny je kód typu transakce
Assert::count(5, $s->transactions);

// součet pohybů sedí na zůstatky
$sum = array_reduce($s->transactions, static fn($carry, $t) => $carry->plus($t->amount), $s->openingBalance);
Assert::same((string) $s->closingBalance, (string) $sum);

[$in, $out, $partial, $own, $storno] = $s->transactions;
Assert::same('5001', $in->externalId);
Assert::same('2026-03-05', $in->bookedOn->format('Y-m-d'));
Assert::same('10000.00', (string) $in->amount);
Assert::same('2001234567/2010', (string) $in->counterparty);
Assert::same('2611000001', $in->variableSymbol);
Assert::same('0308', $in->constantSymbol);
Assert::null($in->specificSymbol);
Assert::same('PŘÍCHOZÍ PLATBA Z JI', $in->counterpartyName);
Assert::same('Faktura 2611000001 – díky, Kvído', $in->message);
Assert::same('2', $in->raw['accountingCode']);
Assert::same('0150', $in->raw['currencyCode']);

Assert::same('-1250.50', (string) $out->amount);
Assert::same('19-123457/0100', (string) $out->counterparty);
Assert::null($out->variableSymbol);
Assert::null($out->constantSymbol);
Assert::null($out->message);

Assert::same('4000.00', (string) $partial->amount);
Assert::same('670100-2299887766/6210', (string) $own->counterparty);
Assert::same('1234', $own->specificSymbol);
Assert::same('300.00', (string) $storno->amount); // storno debetu = připsání

// stejný obsah v UTF-8 (např. po úpravě v editoru) dá stejný výsledek
$utf8 = $parser->parse((string) iconv('WINDOWS-1250', 'UTF-8', $content))[0];
Assert::same('Faktura 2611000001 – díky, Kvído', $utf8->transactions[0]->message);
Assert::same('PŘÍCHOZÍ PLATBA Z JI', $utf8->transactions[0]->counterpartyName);
Assert::same('10000.00', (string) $utf8->transactions[0]->amount);

// více výpisů v jednom souboru, LF konce řádků
$lines = explode("\r\n", trim($content));
$second = str_replace('6701002212345678', '0000002200000001', $lines[0]);
$multi = $parser->parse(implode("\n", [...$lines, $second, $lines[3]]));
Assert::count(2, $multi);
Assert::same('2200000001', (string) $multi[1]->account);
Assert::count(1, $multi[1]->transactions);

// chyby formátu s číslem řádku
$e = Assert::exception(fn() => $parser->parse($lines[1]), StatementParseError::class);
Assert::same('bank.parse.missing_header', $e->errorCode);
$badCode = substr_replace($lines[1], '9', 60, 1);
$e = Assert::exception(fn() => $parser->parse($lines[0] . "\n" . $badCode), StatementParseError::class);
Assert::same('bank.parse.accounting_code', $e->errorCode);
Assert::same(2, $e->params['line']);
$badDate = substr_replace($lines[1], '320326', 122, 6);
Assert::same('bank.parse.date', Assert::exception(fn() => $parser->parse($lines[0] . "\n" . $badDate), StatementParseError::class)->errorCode);
Assert::same('bank.parse.line_too_short', Assert::exception(fn() => $parser->parse(substr($lines[0], 0, 80)), StatementParseError::class)->errorCode);
Assert::same('bank.parse.unknown_record', Assert::exception(fn() => $parser->parse($lines[0] . "\nxyz"), StatementParseError::class)->errorCode);

// registr formátů: autodetekce, výslovný formát, nerozpoznaný soubor
$reader = new BankStatementReader([$parser]);
Assert::same(['abo'], $reader->formats());
Assert::same('abo', $reader->read($content, 'x.txt')['format']);
Assert::same('abo', $reader->read($content, 'x.txt', 'abo')['format']);
Assert::same('bank.import.unknown_format', Assert::exception(fn() => $reader->read($content, 'x', 'csv'), DomainError::class)->errorCode);
$e = Assert::exception(fn() => $reader->read("Datum;Částka\n", 'x.csv'), DomainError::class);
Assert::same('bank.import.format_not_detected', $e->errorCode);
Assert::same('ABO', $e->params['formats']);

// číslo účtu: úvodní nuly, kód banky
Assert::true(AccountNumber::parse('000019-0000123457/0100')?->sameAs(AccountNumber::parse('19-123457')) ?? false);
Assert::false(AccountNumber::parse('19-123457/0100')?->sameAs(AccountNumber::parse('19-123457/0800')) ?? true);
Assert::null(AccountNumber::parse('000000-0000000000'));
