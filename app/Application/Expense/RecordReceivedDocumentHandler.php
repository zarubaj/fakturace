<?php

declare(strict_types=1);

namespace App\Application\Expense;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Account\AccountRepository;
use App\Model\Company\CompanyRepository;
use App\Model\Document\Document;
use App\Model\Document\DocumentDirection;
use App\Model\Document\DocumentRepository;
use App\Model\NumberSeries\NumberAllocator;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/** Zaevidování (schválení) konceptu přijatého dokladu: interní číslo z řady PF k datu přijetí. */
final class RecordReceivedDocumentHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly AccountRepository $accounts,
		private readonly DocumentRepository $documents,
		private readonly NumberAllocator $allocator,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	public function handle(TenantContext $ctx, int $id): ReceivedDocumentDto
	{
		$ctx->requireScope('expenses:write');
		return $this->transaction->run(function () use ($ctx, $id): ReceivedDocumentDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$document = $this->documents->get($company->getId(), $id, DocumentDirection::Received);
			$this->recordDocument($ctx, $document);
			return ReceivedDocumentDto::from($document, $this->clock->today());
		});
	}


	/** @internal v transakci volajícího (i SaveReceivedDocumentHandler s record: true) */
	public function recordDocument(TenantContext $ctx, Document $document): void
	{
		$document->assertDraft();
		$series = $document->getNumberSeries() ?? throw new DomainError('invoice.issue.no_series');
		$date = $document->getReceivedAt() ?? $document->getIssueDate();
		$number = $this->allocator->allocate($series, $date);
		$user = $ctx->userId === null ? null : $this->accounts->getUser($ctx->userId);
		$document->record($number, $user, $this->clock->now());
		$this->transaction->flush();
		$this->audit->record($ctx, 'document.received_recorded', 'document', $document->getId(), [
			'number' => $number->number,
			'supplierNumber' => $document->getSupplierNumber(),
			'total' => (string) $document->getTotal()->getAmount(),
		]);
	}
}
