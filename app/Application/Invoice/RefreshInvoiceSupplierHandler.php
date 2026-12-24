<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Pdf\InvoicePdfService;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentRepository;
use App\Model\Document\DocumentStatus;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/**
 * Obnoví snapshot dodavatele (údaje firmy a bankovního účtu) na vystaveném nezamčeném dokladu – při běžné
 * úpravě se nemění. Nový hash a PDF.
 */
final class RefreshInvoiceSupplierHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly InvoicePdfService $pdf,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	public function handle(TenantContext $ctx, int $id, IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): InvoiceDto
	{
		$ctx->requireScope('invoices:write');
		return $this->transaction->run(function () use ($ctx, $kind, $id): InvoiceDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$document = $this->documents->get($company->getId(), $id, type: $kind->documentType());
			if ($document->getStatus() !== DocumentStatus::Issued) {
				throw new DomainError('invoice.edit.not_issued');
			}
			$previousHash = $document->getContentHash();
			$document->refreshSupplier();
			$document->replacePdf($this->pdf->storeRevision($document));
			$this->transaction->flush();
			$this->audit->record($ctx, 'document.supplier_refreshed', 'document', $id, [
				'contentHash' => $document->getContentHash(),
				'previousContentHash' => $previousHash,
			]);
			return InvoiceDto::from($document, $this->clock->today());
		});
	}
}
