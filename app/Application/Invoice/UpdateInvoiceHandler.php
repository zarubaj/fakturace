<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Pdf\InvoicePdfService;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentCalculator;
use App\Model\Document\DocumentRepository;
use App\Model\Shared\Clock;


/**
 * Úprava dokladu: koncept → úplná náhrada obsahu a přepočet; vystavený nezamčený doklad → totéž bez změny
 * čísla, řady a VS, nový content_hash a nové PDF (starý soubor zůstává v úložišti); zamčený nebo stornovaný
 * → DocumentNotEditable (409).
 */
final class UpdateInvoiceHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly InvoiceDraftMapper $mapper,
		private readonly DocumentCalculator $calculator,
		private readonly InvoicePdfService $pdf,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	/** @param array<mixed> $input InvoiceInputs::invoice() */
	public function handle(TenantContext $ctx, int $id, array $input, IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): InvoiceDto
	{
		$ctx->requireScope('invoices:write');
		return $this->transaction->run(function () use ($ctx, $kind, $id, $input): InvoiceDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$document = $this->documents->get($company->getId(), $id, type: $kind->documentType());
			$document->assertEditable();
			$data = $this->mapper->map($ctx, $company, $input, $kind->documentType(), defaultSeries: $document->isDraft());
			if ($document->isDraft()) {
				$document->updateDraft($data, $this->calculator);
				$this->audit->record($ctx, 'document.draft_updated', 'document', $id, ['total' => (string) $document->getTotal()->getAmount()]);
			} else {
				$previousHash = $document->getContentHash();
				$previousPdf = $document->getPdfFile()?->getId();
				$document->updateIssued($data, $this->calculator);
				$this->transaction->flush(); // položky před PDF (trigger je povolí, doklad není zamčený)
				$document->replacePdf($this->pdf->storeRevision($document));
				$this->transaction->flush(); // id nového souboru pro DTO
				$this->audit->record($ctx, 'document.issued_updated', 'document', $id, [
					'total' => (string) $document->getTotal()->getAmount(),
					'contentHash' => $document->getContentHash(),
					'previousContentHash' => $previousHash,
					'previousPdfFileId' => $previousPdf,
				]);
			}
			return InvoiceDto::from($document, $this->clock->today());
		});
	}
}
