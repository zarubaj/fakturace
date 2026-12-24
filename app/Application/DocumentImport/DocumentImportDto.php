<?php

declare(strict_types=1);

namespace App\Application\DocumentImport;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Model\DocumentImport\DocumentImport;


/** Dávka importu dokladů v historii. */
final readonly class DocumentImportDto extends Dto
{
	public function __construct(
		public int $id,
		/** issued | received */
		public string $direction,
		public string $format,
		public string $filename,
		public int $documentCount,
		public int $importedCount,
		public int $duplicateCount,
		public int $failedCount,
		public string $createdAt,
		public ?string $createdBy,
	) {
	}


	public static function from(DocumentImport $i): self
	{
		return new self(
			$i->getId(), $i->getDirection()->value, $i->getFormat(), $i->getFilename(),
			$i->getDocumentCount(), $i->getImportedCount(), $i->getDuplicateCount(), $i->getFailedCount(),
			(string) Formats::dateTime($i->getCreatedAt()), $i->getCreatedBy()?->getName(),
		);
	}
}
