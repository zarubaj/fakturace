<?php

declare(strict_types=1);

namespace App\Application\Expense;

use App\Application\Invoice\DeletePaymentHandler;
use App\Application\Invoice\RecordPaymentHandler;
use App\Application\Shared\TenantContext;
use App\Model\Document\DocumentDirection;
use App\Model\Shared\Clock;


/** Úhrada přijatého dokladu dodavateli (ručně); datum úhrady je datum výdaje v daňové evidenci. */
final class RecordReceivedPaymentHandler
{
	public function __construct(
		private readonly RecordPaymentHandler $payments,
		private readonly DeletePaymentHandler $deletePayment,
		private readonly Clock $clock,
	) {
	}


	/** @param array<mixed> $input InvoiceInputs::payment() */
	public function handle(TenantContext $ctx, int $documentId, array $input): ReceivedDocumentDto
	{
		return ReceivedDocumentDto::from($this->payments->record($ctx, $documentId, $input, DocumentDirection::Received), $this->clock->today());
	}


	/** smazání ruční úhrady (úhradu z výpisu ruší Banka) */
	public function delete(TenantContext $ctx, int $documentId, int $paymentId): ReceivedDocumentDto
	{
		return ReceivedDocumentDto::from($this->deletePayment->delete($ctx, $paymentId, $documentId, DocumentDirection::Received), $this->clock->today());
	}
}
