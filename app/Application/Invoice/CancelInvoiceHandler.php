<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Company\CompanyRepository;
use App\Model\Document\Document;
use App\Model\Document\DocumentRepository;
use App\Model\Shared\Clock;


/** issued → cancelled: povinný důvod, bez plateb; číslo zůstává, PDF se nemění. */
final class CancelInvoiceHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	/**
	 * Faktura vzniklá z výzvy k úhradě: platby se vrátí na výzvu, ta je zase „uhrazená bez faktury“ a fakturu k ní jde
	 * vystavit znovu ručně. Volá i smazání faktury.
	 */
	public function reopenProforma(TenantContext $ctx, Document $invoice): void
	{
		$proforma = $invoice->getSourceProforma();
		if ($proforma === null || $proforma->getRelatedDocument() !== $invoice) {
			return;
		}
		$proforma->reopenFrom($invoice);
		$this->audit->record($ctx, 'proforma.reopened', 'document', $proforma->getId(), [
			'invoiceId' => $invoice->getId(),
			'invoiceNumber' => $invoice->getNumber(),
			'paidAmount' => (string) $proforma->getPaidAmount()->getAmount(),
		]);
	}


	/** Faktura: storno s povinným důvodem. Výzva k úhradě ($kind PaymentRequest): zrušení, důvod nepovinný. */
	public function handle(TenantContext $ctx, int $id, string $reason, IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): InvoiceDto
	{
		$ctx->requireScope('invoices:write');
		if (trim($reason) === '' && $kind === IssuedDocumentKind::Invoice) {
			throw ValidationFailed::field('reason', 'required');
		}
		return $this->transaction->run(function () use ($ctx, $id, $reason, $kind): InvoiceDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$document = $this->documents->get($company->getId(), $id, type: $kind->documentType());
			$this->reopenProforma($ctx, $document);
			$document->cancel($reason, $this->clock->now());
			$this->audit->record($ctx, $kind === IssuedDocumentKind::PaymentRequest ? 'proforma.cancelled' : 'document.cancelled', 'document', $id, ['reason' => trim($reason)]);
			return InvoiceDto::from($document, $this->clock->today());
		});
	}
}
