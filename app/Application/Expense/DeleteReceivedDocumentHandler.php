<?php

declare(strict_types=1);

namespace App\Application\Expense;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentDirection;
use App\Model\Document\DocumentRepository;
use App\Model\NumberSeries\NumberAllocator;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/**
 * Smazání přijatého dokladu: koncept úplně, zaevidovaný bez úhrad jako soft delete; jeho číslo se vrátí řadě,
 * jen když je poslední v období (jinak v interní řadě zůstane mezera).
 */
final class DeleteReceivedDocumentHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly NumberAllocator $allocator,
		private readonly AttachmentService $attachments,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	public function handle(TenantContext $ctx, int $id): void
	{
		$ctx->requireScope('expenses:write');
		$this->transaction->run(function () use ($ctx, $id): void {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$document = $this->documents->get($company->getId(), $id, DocumentDirection::Received);
			$payload = [
				'number' => $document->getNumber(),
				'supplier' => $document->getSupplier()->name,
				'supplierNumber' => $document->getSupplierNumber(),
				'total' => (string) $document->getTotal()->getAmount(),
			];
			if ($document->isDraft()) {
				foreach ($document->getAttachments() as $attachment) {
					$this->attachments->detach($document, $attachment);
				}
				$this->audit->record($ctx, 'document.draft_deleted', 'document', $id, $payload);
				$this->documents->remove($document);
				return;
			}
			$series = $document->getNumberSeries();
			$date = $document->getReceivedAt() ?? $document->getIssueDate();
			$number = $document->softDelete($this->clock->now());
			if ($series !== null) {
				try {
					$this->allocator->release($series, $date, $number);
				} catch (DomainError) {
					// není poslední – číslo zůstane neobsazené
				}
			}
			$this->audit->record($ctx, 'document.deleted', 'document', $id, $payload);
		});
	}
}
