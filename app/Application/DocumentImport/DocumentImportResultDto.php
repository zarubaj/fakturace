<?php

declare(strict_types=1);

namespace App\Application\DocumentImport;

use App\Application\Shared\Dto;
use App\Application\Shared\ListOf;


/** Výsledek importu (nebo náhledu – dryRun) souborů dokladů. */
final readonly class DocumentImportResultDto extends Dto
{
	/** @param list<ImportedDocumentDto> $documents */
	public function __construct(
		/** id dávky; null u náhledu */
		public ?int $importId,
		public bool $dryRun,
		public string $direction,
		#[ListOf(ImportedDocumentDto::class)]
		public array $documents,
		/** připravené k importu (náhled) */
		public int $readyCount,
		public int $importedCount,
		public int $duplicateCount,
		public int $failedCount,
		/** nově založené (u náhledu zakládané) kontakty */
		public int $newContactCount,
	) {
	}


	/** @param list<ImportedDocumentDto> $documents */
	public static function of(?int $importId, bool $dryRun, string $direction, array $documents, int $newContacts): self
	{
		$count = static fn(string $status): int => count(array_filter($documents, static fn(ImportedDocumentDto $d) => $d->status === $status));
		return new self(
			$importId, $dryRun, $direction, $documents,
			$count(ImportedDocumentDto::Ready), $count(ImportedDocumentDto::Imported), $count(ImportedDocumentDto::Duplicate), $count(ImportedDocumentDto::Error),
			$newContacts,
		);
	}
}
