<?php

declare(strict_types=1);

namespace App\Application\Expense;

use App\Application\Shared\AuditEntryDto;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentDirection;
use App\Model\Document\DocumentRepository;
use App\Model\Shared\Clock;


final class GetReceivedDocumentQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly Clock $clock,
		private readonly AuditLog $audit,
	) {
	}


	/** @return list<AuditEntryDto> historie dokladu */
	public function audit(TenantContext $ctx, int $id): array
	{
		$ctx->requireScope('expenses:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$document = $this->documents->get($company->getId(), $id, DocumentDirection::Received);
		return $this->audit->history($ctx->accountId, 'document', $document->getId());
	}


	public function handle(TenantContext $ctx, int $id): ReceivedDocumentDto
	{
		$ctx->requireScope('expenses:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return ReceivedDocumentDto::from($this->documents->get($company->getId(), $id, DocumentDirection::Received), $this->clock->today());
	}
}
