<?php

declare(strict_types=1);

namespace App\Application\DocumentImport;

use App\Model\DocumentImport\DocumentParseError;
use App\Model\DocumentImport\DocumentSourceParser;
use App\Model\DocumentImport\SourceArchive;
use App\Model\DocumentImport\SourceFile;
use App\Model\Shared\DomainError;


/**
 * Registr formátů dokladů pro import. Soubor se přiřadí parseru podle kódu formátu nebo autodetekcí (první
 * parser, jehož detect() soubor přijme); nerozpozná-li ho žádný, zkusí se obecné archivy (ZIP s mnoha soubory).
 * Soubory v archivu, které žádný parser nepozná (PDF k ISDOC apod.), se přeskočí.
 *
 * Další formát = nová implementace DocumentSourceParser v services.neon, další archiv = SourceArchive.
 * Chyba jednoho souboru nezastaví ostatní – vrací se u souboru.
 */
final class DocumentSourceReader
{
	/** @var array<string, DocumentSourceParser> */
	private array $parsers = [];


	/**
	 * @param list<DocumentSourceParser> $parsers
	 * @param list<SourceArchive> $archives
	 */
	public function __construct(
		array $parsers,
		private readonly array $archives,
	) {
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
	 * @param list<SourceFile> $files
	 * @return list<SourceDocument> v pořadí souborů (a dokladů v nich)
	 * @throws DomainError neznámý formát
	 */
	public function read(array $files, ?string $format = null): array
	{
		$forced = $format === null ? null : ($this->parsers[$format] ?? throw new DomainError('import.unknown_format', ['format' => $format]));
		$result = [];
		foreach ($files as $file) {
			$parser = $this->parserFor($file, $forced);
			if ($parser !== null) {
				array_push($result, ...$this->parse($parser, $file));
				continue;
			}
			try {
				$entries = $this->unpack($file);
			} catch (DocumentParseError $e) {
				$result[] = new SourceDocument($file->filename, $file->content, errorCode: $e->errorCode, errorParams: $e->params);
				continue;
			}
			if ($entries === null) {
				// vynucený formát bez rozpoznání: parser dostane soubor i tak (třeba XML bez přípony)
				$result = [...$result, ...($forced !== null ? $this->parse($forced, $file) : [$this->notDetected($file)])];
				continue;
			}
			$found = false;
			foreach ($entries as $entry) {
				$entry = new SourceFile($file->filename . '/' . $entry->filename, $entry->content);
				$parser = $this->parserFor($entry, $forced);
				if ($parser !== null) {
					$found = true;
					array_push($result, ...$this->parse($parser, $entry));
				}
			}
			if (!$found) {
				$result[] = new SourceDocument($file->filename, '', errorCode: 'import.archive_empty', errorParams: ['formats' => $this->formatList()]);
			}
		}
		return $result;
	}


	/** @return list<SourceDocument> */
	private function parse(DocumentSourceParser $parser, SourceFile $file): array
	{
		try {
			return array_map(
				static fn($document) => new SourceDocument($file->filename, $file->content, $document),
				$parser->parse($file->content, $file->filename),
			);
		} catch (DocumentParseError $e) {
			return [new SourceDocument($file->filename, $file->content, errorCode: $e->errorCode, errorParams: $e->params)];
		}
	}


	/** vynucený formát jen pro soubory, které parser pozná; jinak autodetekce */
	private function parserFor(SourceFile $file, ?DocumentSourceParser $forced): ?DocumentSourceParser
	{
		if ($forced !== null) {
			return $forced->detect($file->content, $file->filename) ? $forced : null;
		}
		foreach ($this->parsers as $parser) {
			if ($parser->detect($file->content, $file->filename)) {
				return $parser;
			}
		}
		return null;
	}


	/** @return list<SourceFile>|null */
	private function unpack(SourceFile $file): ?array
	{
		foreach ($this->archives as $archive) {
			$entries = $archive->unpack($file->content, $file->filename);
			if ($entries !== null) {
				return $entries;
			}
		}
		return null;
	}


	private function notDetected(SourceFile $file): SourceDocument
	{
		return new SourceDocument($file->filename, $file->content, errorCode: 'import.format_not_detected', errorParams: ['formats' => $this->formatList()]);
	}


	private function formatList(): string
	{
		return implode(', ', array_map('strtoupper', $this->formats()));
	}
}
