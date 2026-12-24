<?php

declare(strict_types=1);

namespace App\Application\Expense;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentDirection;
use App\Model\Document\DocumentRepository;
use App\Model\Shared\Clock;


/** Storno zaevidovaného přijatého dokladu bez úhrad (číslo zůstává). */
final class CancelReceivedDocumentHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	public function handle(TenantContext $ctx, int $id, string $reason): ReceivedDocumentDto
	{
		$ctx->requireScope('expenses:write');
		return $this->transaction->run(function () use ($ctx, $id, $reason): ReceivedDocumentDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$document = $this->documents->get($company->getId(), $id, DocumentDirection::Received);
			$document->cancel($reason, $this->clock->now());
			$this->audit->record($ctx, 'document.cancelled', 'document', $id, ['reason' => $reason]);
			return ReceivedDocumentDto::from($document, $this->clock->today());
		});
	}
}
