<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentRepository;
use App\Model\Shared\Clock;


/** Odemknutí odeslaného dokladu pro úpravy (výslovná, auditovaná akce); historie odeslání zůstává. */
final class UnlockInvoiceHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	public function handle(TenantContext $ctx, int $id, ?string $reason = null, IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): InvoiceDto
	{
		$ctx->requireScope('mail:send');
		// odemčení ruší ochranu neměnnosti – jen s právem doklady měnit (samotné mail:send nestačí)
		$ctx->requireScope('invoices:write');
		return $this->transaction->run(function () use ($ctx, $kind, $id, $reason): InvoiceDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$document = $this->documents->get($company->getId(), $id, type: $kind->documentType());
			$document->unlock();
			$this->audit->record($ctx, 'document.unlocked', 'document', $id, [
				'sentAt' => $document->getSentAt()?->format(\DATE_ATOM),
				'reason' => trim((string) $reason),
			]);
			return InvoiceDto::from($document, $this->clock->today());
		});
	}
}
