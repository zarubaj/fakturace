<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Model\Bank\ParsedStatement;
use App\Model\Bank\StatementParser;
use App\Model\Shared\DomainError;


/**
 * Registr parserů výpisů. Formát se vybere podle kódu, nebo se rozpozná podle obsahu (první parser, jehož
 * detect() soubor přijme). Další formát = nová implementace StatementParser v services.neon, nic dalšího.
 */
final class BankStatementReader
{
	/** @var array<string, StatementParser> */
	private array $parsers = [];


	/** @param list<StatementParser> $parsers */
	public function __construct(array $parsers)
	{
		foreach ($parsers as $parser) {
			$this->parsers[$parser->format()] = $parser;
		}
	}


	/** @return list<string> kódy podporovaných formátů */
	public function formats(): array
	{
		return array_keys($this->parsers);
	}


	/**
	 * @return array{format: string, statements: non-empty-list<ParsedStatement>}
	 * @throws DomainError neznámý / nerozpoznaný formát
	 * @throws \App\Model\Bank\StatementParseError
	 */
	public function read(string $content, string $filename, ?string $format = null): array
	{
		$parser = $format !== null
			? ($this->parsers[$format] ?? throw new DomainError('bank.import.unknown_format', ['format' => $format]))
			: $this->detect($content, $filename);
		return ['format' => $parser->format(), 'statements' => $parser->parse($content)];
	}


	private function detect(string $content, string $filename): StatementParser
	{
		foreach ($this->parsers as $parser) {
			if ($parser->detect($content, $filename)) {
				return $parser;
			}
		}
		throw new DomainError('bank.import.format_not_detected', ['formats' => implode(', ', array_map('strtoupper', $this->formats()))]);
	}
}
