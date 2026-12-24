<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Shared\AuditLog;
use App\Application\Shared\Formats;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;
use App\Model\Document\Document;
use App\Model\Document\DocumentDirection;
use App\Model\Document\DocumentType;
use App\Model\Document\DocumentRepository;
use App\Model\Shared\Clock;


/** Smazání ruční platby (bez vazby na bankovní transakci) vrátí stav úhrady zpět. */
final class DeletePaymentHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	public function handle(TenantContext $ctx, int $paymentId, ?int $documentId = null, IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): InvoiceDto
	{
		return InvoiceDto::from($this->delete($ctx, $paymentId, $documentId, DocumentDirection::Issued, $kind->documentType()), $this->clock->today());
	}


	/** smazání ruční platby dokladu daného směru; vrací doklad s přepočtenou úhradou */
	public function delete(TenantContext $ctx, int $paymentId, ?int $documentId, DocumentDirection $direction, ?DocumentType $type = null): Document
	{
		$ctx->requireScope('payments:write');
		return $this->transaction->run(function () use ($ctx, $paymentId, $documentId, $direction, $type): Document {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$payment = $this->documents->getPayment($company->getId(), $paymentId);
			$document = $payment->getDocument();
			if (($documentId !== null && $document->getId() !== $documentId) || $document->getDirection() !== $direction
				|| ($type !== null && $document->getType() !== $type)) {
				throw \App\Model\Shared\NotFound::entity('payment', $paymentId);
			}
			$document->removePayment($payment);
			$this->documents->remove($payment);
			$this->audit->record($ctx, 'payment.deleted', 'document', $document->getId(), [
				'paymentId' => $paymentId,
				'amount' => Formats::amount($payment->getAmount()),
				'paymentStatus' => $document->getPaymentStatus()->value,
			]);
			return $document;
		});
	}
}
