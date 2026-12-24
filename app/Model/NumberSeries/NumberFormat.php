<?php

declare(strict_types=1);

namespace App\Model\NumberSeries;


/**
 * Formát čísla dokladu: placeholdery {YYYY}, {YY}, {MM} a právě jeden blok {N…N} (2–8 znaků, doplněno nulami),
 * vše ostatní je literál. Variabilní symbol = všechny číslice čísla v pořadí (max. 10).
 *
 * Příklad: `{YY}11{NNNNNN}` + rok 2026 + pořadí 1 → `2611000001`.
 */
final class NumberFormat
{
	public const int MaxVariableSymbolLength = 10;

	/** @var list<array{type: 'literal'|'YYYY'|'YY'|'MM'|'N', value: string}> */
	private array $tokens;

	private int $sequenceLength = 0;


	/** @throws InvalidNumberFormat */
	public function __construct(
		public readonly string $format,
	) {
		$this->tokens = self::tokenize($format);
		$sequenceBlocks = array_filter($this->tokens, static fn(array $t): bool => $t['type'] === 'N');
		if (count($sequenceBlocks) !== 1) {
			throw new InvalidNumberFormat('number_series.format.sequence_count');
		}
		$this->sequenceLength = strlen(array_values($sequenceBlocks)[0]['value']);
		if ($this->sequenceLength < 2 || $this->sequenceLength > 8) {
			throw new InvalidNumberFormat('number_series.format.sequence_length');
		}
		if (strlen($this->format) > 50) {
			throw new InvalidNumberFormat('number_series.format.too_long');
		}
		if ($this->variableSymbolLength() > self::MaxVariableSymbolLength) {
			throw new InvalidNumberFormat('number_series.format.vs_too_long', ['max' => self::MaxVariableSymbolLength]);
		}
		if ($this->variableSymbolLength() === 0) {
			throw new InvalidNumberFormat('number_series.format.vs_empty');
		}
	}


	/** @throws InvalidNumberFormat formát neodpovídá periodě resetu (rok vyžaduje {YYYY}/{YY}, měsíc navíc {MM}) */
	public function assertSupports(ResetPeriod $period): void
	{
		$types = array_column($this->tokens, 'type');
		$hasYear = in_array('YYYY', $types, true) || in_array('YY', $types, true);
		if (($period === ResetPeriod::Year || $period === ResetPeriod::Month) && !$hasYear) {
			throw new InvalidNumberFormat('number_series.format.year_required');
		}
		if ($period === ResetPeriod::Month && !in_array('MM', $types, true)) {
			throw new InvalidNumberFormat('number_series.format.month_required');
		}
	}


	public function getSequenceLength(): int
	{
		return $this->sequenceLength;
	}


	public function maxSequence(): int
	{
		return 10 ** $this->sequenceLength - 1;
	}


	/** @throws InvalidNumberFormat pořadí se do bloku {N…N} nevejde */
	public function format(int $sequence, \DateTimeImmutable $date): string
	{
		if ($sequence < 1 || $sequence > $this->maxSequence()) {
			throw new InvalidNumberFormat('number_series.sequence_overflow', ['max' => $this->maxSequence()]);
		}
		$result = '';
		foreach ($this->tokens as $token) {
			$result .= match ($token['type']) {
				'literal' => $token['value'],
				'YYYY' => $date->format('Y'),
				'YY' => $date->format('y'),
				'MM' => $date->format('m'),
				'N' => str_pad((string) $sequence, $this->sequenceLength, '0', STR_PAD_LEFT),
			};
		}
		return $result;
	}


	/**
	 * Rozloží číslo podle formátu.
	 * @return array{sequence: int, year: ?int, month: ?int}|null null = číslo formátu neodpovídá
	 */
	public function parse(string $number): ?array
	{
		if (!preg_match($this->regex(capture: true), $number, $m)) {
			return null;
		}
		$year = null;
		if (isset($m['yyyy']) && $m['yyyy'] !== '') {
			$year = (int) $m['yyyy'];
		} elseif (isset($m['yy']) && $m['yy'] !== '') {
			$year = 2000 + (int) $m['yy'];
		}
		$month = isset($m['mm']) && $m['mm'] !== '' ? (int) $m['mm'] : null;
		if ($month !== null && ($month < 1 || $month > 12)) {
			return null;
		}
		$sequence = (int) $m['n'];
		return $sequence < 1 ? null : ['sequence' => $sequence, 'year' => $year, 'month' => $month];
	}


	/** odpovídá číslo formátu a zároveň období daného data (rok, měsíc)? */
	public function matchesDate(string $number, \DateTimeImmutable $date): bool
	{
		$parsed = $this->parse($number);
		return $parsed !== null
			&& ($parsed['year'] === null || $parsed['year'] === (int) $date->format('Y'))
			&& ($parsed['month'] === null || $parsed['month'] === (int) $date->format('n'));
	}


	/** PCRE vzor čísla (pro kontrolu kolize formátů dvou řad a rozbor ručně zadaného čísla) */
	public function regex(bool $capture = false): string
	{
		$pattern = '';
		foreach ($this->tokens as $token) {
			$pattern .= match ($token['type']) {
				'literal' => preg_quote($token['value'], '~'),
				'YYYY' => $capture ? '(?<yyyy>\d{4})' : '\d{4}',
				'YY' => $capture ? '(?<yy>\d{2})' : '\d{2}',
				'MM' => $capture ? '(?<mm>\d{2})' : '\d{2}',
				'N' => $capture ? '(?<n>\d{' . $this->sequenceLength . '})' : '\d{' . $this->sequenceLength . '}',
			};
		}
		return '~^' . $pattern . '$~D';
	}


	/** Vzor čísel jednoho období (pro MySQL REGEXP): placeholdery data nahrazené hodnotami z data. */
	public function periodSqlRegex(\DateTimeImmutable $date, ResetPeriod $period): string
	{
		$pattern = '';
		foreach ($this->tokens as $token) {
			$pattern .= match ($token['type']) {
				'literal' => self::sqlQuote($token['value']),
				'YYYY' => $period === ResetPeriod::Never ? '[0-9]{4}' : $date->format('Y'),
				'YY' => $period === ResetPeriod::Never ? '[0-9]{2}' : $date->format('y'),
				'MM' => $period === ResetPeriod::Month ? $date->format('m') : '[0-9]{2}',
				'N' => '[0-9]{' . $this->sequenceLength . '}',
			};
		}
		return '^' . $pattern . '$';
	}


	/** kolidují formáty dvou řad (stejný vzor po nahrazení placeholderů)? */
	public function collidesWith(self $other): bool
	{
		return $this->regex() === $other->regex();
	}


	/** variabilní symbol z čísla dokladu: všechny číslice v pořadí */
	public static function variableSymbolOf(string $number): string
	{
		return (string) preg_replace('~\D~', '', $number);
	}


	private function variableSymbolLength(): int
	{
		$length = 0;
		foreach ($this->tokens as $token) {
			$length += match ($token['type']) {
				'literal' => strlen(self::variableSymbolOf($token['value'])),
				'YYYY' => 4,
				'YY', 'MM' => 2,
				'N' => $this->sequenceLength,
			};
		}
		return $length;
	}


	/**
	 * @return list<array{type: 'literal'|'YYYY'|'YY'|'MM'|'N', value: string}>
	 * @throws InvalidNumberFormat
	 */
	private static function tokenize(string $format): array
	{
		if (trim($format) === '') {
			throw new InvalidNumberFormat('number_series.format.empty');
		}
		$parts = preg_split('~(\{[^}]*\})~', $format, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
		$tokens = [];
		foreach ($parts === false ? [] : $parts as $part) {
			if ($part[0] !== '{') {
				if (str_contains($part, '{') || str_contains($part, '}')) {
					throw new InvalidNumberFormat('number_series.format.unknown_placeholder', ['placeholder' => $part]);
				}
				$tokens[] = ['type' => 'literal', 'value' => $part];
				continue;
			}
			$inner = substr($part, 1, -1);
			$tokens[] = match (true) {
				$inner === 'YYYY' => ['type' => 'YYYY', 'value' => $inner],
				$inner === 'YY' => ['type' => 'YY', 'value' => $inner],
				$inner === 'MM' => ['type' => 'MM', 'value' => $inner],
				$inner !== '' && trim($inner, 'N') === '' => ['type' => 'N', 'value' => $inner],
				default => throw new InvalidNumberFormat('number_series.format.unknown_placeholder', ['placeholder' => $part]),
			};
		}
		return $tokens;
	}


	/** literál pro MySQL REGEXP (ICU): escapují se jen metaznaky regulárních výrazů */
	private static function sqlQuote(string $literal): string
	{
		return (string) preg_replace('~[.\\\\+*?\[^\]$(){}|\-]~', '\\\\$0', $literal);
	}
}
