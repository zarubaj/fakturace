<?php

declare(strict_types=1);

namespace App\Application\Pdf;

use App\Model\Document\DocumentRepository;


/** Regenerace PDF ze snapshotu v DB (CLI pdf:regenerate) – DB je zdroj pravdy, soubory se nemažou. */
final class RegenerateDocumentPdfHandler
{
	public function __construct(
		private readonly DocumentRepository $documents,
		private readonly InvoicePdfService $pdf,
	) {
	}


	/**
	 * @param bool $onlyMissing jen doklady, jejichž soubor chybí
	 * @return list<int> id dokladů, kterým se PDF vytvořilo
	 */
	public function handle(?int $documentId = null, bool $onlyMissing = true): array
	{
		$ids = $documentId !== null ? [$documentId] : $this->documents->issuedIds();
		$done = [];
		foreach ($ids as $id) {
			$document = $this->documents->getById($id);
			if ($document->getPdfFile() === null || ($onlyMissing && !$this->pdf->isMissing($document))) {
				continue;
			}
			$this->pdf->regenerate($document);
			$done[] = $id;
		}
		return $done;
	}
}
