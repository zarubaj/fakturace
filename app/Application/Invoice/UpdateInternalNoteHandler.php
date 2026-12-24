<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentRepository;
use App\Model\Shared\Clock;


/** Interní poznámka – editovatelná i po vystavení. */
final class UpdateInternalNoteHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	public function handle(TenantContext $ctx, int $id, string $note, IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): InvoiceDto
	{
		$ctx->requireScope('invoices:write');
		return $this->transaction->run(function () use ($ctx, $kind, $id, $note): InvoiceDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$document = $this->documents->get($company->getId(), $id, type: $kind->documentType());
			$document->updateInternalNote(mb_substr($note, 0, 65535));
			$this->audit->record($ctx, 'document.internal_note_updated', 'document', $id);
			return InvoiceDto::from($document, $this->clock->today());
		});
	}
}
