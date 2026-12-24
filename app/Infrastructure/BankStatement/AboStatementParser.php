<?php

declare(strict_types=1);

namespace App\Infrastructure\BankStatement;

use App\Model\Bank\AccountNumber;
use App\Model\Bank\ParsedStatement;
use App\Model\Bank\ParsedTransaction;
use App\Model\Bank\StatementParseError;
use App\Model\Bank\StatementParser;
use Brick\Math\BigDecimal;


/**
 * Výpis ve formátu ABO / GPC (KPC) – pevná délka řádku 128 znaků, kódování Windows-1250 (UTF-8 se přijme také).
 *
 * - 074 hlavička výpisu: účet, název, počáteční a konečný zůstatek, obraty, číslo výpisu, datum.
 * - 075 pohyb: protiúčet, ID pohybu, částka v haléřích, kód účtování (1 debet, 2 kredit, 4 storno debetu,
 *   5 storno kreditu), VS, „00“ + kód banky protiúčtu + KS, SS, datum valuty, název (20 znaků), kód měny, datum zaúčtování.
 * - 078 / 079 (nepovinné) zpráva pro příjemce – připojí se k předchozímu pohybu; ostatní typy se přeskočí.
 *
 * mBank do pole měny dává vlastní kód typu transakce (např. 0150), proto se měna bere jen z platných
 * číselných kódů ISO 4217 a jinak platí měna účtu.
 */
final class AboStatementParser implements StatementParser
{
	private const array Currencies = ['0203' => 'CZK', '0978' => 'EUR', '0840' => 'USD', '0826' => 'GBP', '0756' => 'CHF', '0985' => 'PLN'];


	public function format(): string
	{
		return 'abo';
	}


	public function detect(string $content, string $filename): bool
	{
		$first = strtok(ltrim($content, "\xEF\xBB\xBF"), "\r\n");
		return $first !== false && str_starts_with($first, '074') && strlen($first) >= 114 && ctype_digit(substr($first, 3, 16));
	}


	public function parse(string $content): array
	{
		$content = ltrim($content, "\xEF\xBB\xBF");
		// pozice polí jsou v bajtech jednobajtového kódování → UTF-8 nejdřív převést do Windows-1250
		if (preg_match('//u', $content) === 1 && preg_match('/[\x80-\xFF]/', $content) === 1) {
			$content = (string) iconv('UTF-8', 'WINDOWS-1250//TRANSLIT', $content);
		}
		$statements = [];
		$header = null;
		$transactions = [];
		foreach (preg_split('~\r\n|\r|\n~', $content) ?: [] as $index => $line) {
			$lineNo = $index + 1;
			if (trim($line) === '') {
				continue;
			}
			$type = substr($line, 0, 3);
			if ($type === '074') {
				if ($header !== null) {
					$statements[] = $this->statement($header, $transactions);
				}
				$header = $this->header($line, $lineNo);
				$transactions = [];
			} elseif ($type === '075') {
				if ($header === null) {
					throw StatementParseError::at('missing_header', $lineNo);
				}
				$transactions[] = $this->transaction($line, $lineNo);
			} elseif (($type === '078' || $type === '079') && $transactions !== []) {
				$last = array_pop($transactions);
				$text = $this->text(substr($line, 3));
				$transactions[] = $text === '' ? $last : $last->withMessage(trim(($last->message ?? '') . ' ' . $text));
			} elseif (!ctype_digit($type)) {
				throw StatementParseError::at('unknown_record', $lineNo);
			}
		}
		if ($header === null) {
			throw StatementParseError::at('missing_header', 1);
		}
		$statements[] = $this->statement($header, $transactions);
		return $statements;
	}


	/** @return array{account: ?AccountNumber, name: string, from: ?\DateTimeImmutable, to: ?\DateTimeImmutable, opening: BigDecimal, closing: BigDecimal, number: string} */
	private function header(string $line, int $lineNo): array
	{
		if (strlen($line) < 114) {
			throw StatementParseError::at('line_too_short', $lineNo);
		}
		return [
			'account' => $this->account(substr($line, 3, 16)),
			'name' => $this->text(substr($line, 19, 20)),
			'from' => $this->date(substr($line, 39, 6), $lineNo, optional: true),
			'opening' => $this->amount(substr($line, 45, 14), substr($line, 59, 1), $lineNo),
			'closing' => $this->amount(substr($line, 60, 14), substr($line, 74, 1), $lineNo),
			'number' => ltrim(substr($line, 105, 3), '0'),
			'to' => $this->date(substr($line, 108, 6), $lineNo, optional: true),
		];
	}


	private function transaction(string $line, int $lineNo): ParsedTransaction
	{
		if (strlen($line) < 97) {
			throw StatementParseError::at('line_too_short', $lineNo);
		}
		$id = ltrim(substr($line, 35, 13), '0 ');
		$amount = $this->amount(substr($line, 48, 12), '+', $lineNo);
		$code = substr($line, 60, 1);
		$amount = match ($code) {
			'1', '5' => $amount->negated(),
			'2', '4' => $amount,
			default => throw StatementParseError::at('accounting_code', $lineNo),
		};
		$bankAndKs = substr($line, 71, 10);
		$valueDate = $this->date(substr($line, 91, 6), $lineNo, optional: true);
		$bookedOn = strlen($line) >= 128 ? $this->date(substr($line, 122, 6), $lineNo, optional: true) : null;
		$currencyCode = strlen($line) >= 122 ? substr($line, 118, 4) : '';
		$raw = [
			'record' => '075',
			'id' => substr($line, 35, 13),
			'accountingCode' => $code,
			'counterAccount' => substr($line, 19, 16),
			'variableSymbol' => substr($line, 61, 10),
			'bankCodeConstantSymbol' => $bankAndKs,
			'specificSymbol' => substr($line, 81, 10),
			'valueDate' => substr($line, 91, 6),
			'name' => $this->text(substr($line, 97, 20)),
			'currencyCode' => $currencyCode,
			'bookingDate' => strlen($line) >= 128 ? substr($line, 122, 6) : '',
		];
		return new ParsedTransaction(
			// bez ID pohybu (některé banky) deduplikuje otisk řádku
			externalId: $id !== '' ? $id : 'line:' . substr(hash('sha256', $line), 0, 32),
			bookedOn: $bookedOn ?? $valueDate ?? throw StatementParseError::at('date', $lineNo),
			amount: $amount,
			counterparty: $this->account(substr($line, 19, 16), substr($bankAndKs, 2, 4)),
			counterpartyName: $raw['name'] !== '' ? $raw['name'] : null,
			variableSymbol: $this->symbol(substr($line, 61, 10)),
			constantSymbol: $this->symbol(substr($bankAndKs, 6, 4)) !== null ? substr($bankAndKs, 6, 4) : null,
			specificSymbol: $this->symbol(substr($line, 81, 10)),
			currency: self::Currencies[$currencyCode] ?? null,
			raw: $raw,
		);
	}


	/**
	 * @param array{account: ?AccountNumber, name: string, from: ?\DateTimeImmutable, to: ?\DateTimeImmutable, opening: BigDecimal, closing: BigDecimal, number: string} $header
	 * @param list<ParsedTransaction> $transactions
	 */
	private function statement(array $header, array $transactions): ParsedStatement
	{
		$currencies = array_values(array_unique(array_filter(array_map(static fn($t) => $t->currency, $transactions))));
		return new ParsedStatement(
			format: $this->format(),
			account: $header['account'],
			transactions: $transactions,
			currency: count($currencies) === 1 ? $currencies[0] : null,
			statementNumber: $header['number'] !== '' ? $header['number'] : null,
			periodFrom: $header['from'],
			periodTo: $header['to'],
			openingBalance: $header['opening'],
			closingBalance: $header['closing'],
			accountName: $header['name'] !== '' ? $header['name'] : null,
		);
	}


	/** 16 číslic = 6 předčíslí + 10 číslo účtu */
	private function account(string $digits, ?string $bankCode = null): ?AccountNumber
	{
		$digits = str_pad(trim($digits), 16, '0', STR_PAD_LEFT);
		return ctype_digit($digits) ? AccountNumber::parse(substr($digits, 0, 6) . '-' . substr($digits, 6), $bankCode) : null;
	}


	private function amount(string $digits, string $sign, int $lineNo): BigDecimal
	{
		if (!ctype_digit($digits)) {
			throw StatementParseError::at('amount', $lineNo);
		}
		$value = BigDecimal::ofUnscaledValue(ltrim($digits, '0') ?: '0', 2);
		return $sign === '-' ? $value->negated() : $value;
	}


	private function date(string $ddmmyy, int $lineNo, bool $optional = false): ?\DateTimeImmutable
	{
		if ($optional && trim($ddmmyy, ' 0') === '') {
			return null;
		}
		$date = \DateTimeImmutable::createFromFormat('!dmy', $ddmmyy, new \DateTimeZone('Europe/Prague'));
		if ($date === false || $date->format('dmy') !== $ddmmyy) {
			throw StatementParseError::at('date', $lineNo);
		}
		return $date;
	}


	private function symbol(string $digits): ?string
	{
		$value = ltrim(trim($digits), '0');
		return $value !== '' && ctype_digit($value) ? $value : null;
	}


	private function text(string $value): string
	{
		return trim((string) iconv('WINDOWS-1250', 'UTF-8//IGNORE', $value));
	}
}
