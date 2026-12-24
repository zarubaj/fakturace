<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Shared\AuditEntryDto;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentRepository;
use App\Model\Shared\Clock;


final class GetInvoiceQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	public function handle(TenantContext $ctx, int $id, IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): InvoiceDto
	{
		$ctx->requireScope('invoices:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$document = $this->documents->get($company->getId(), $id, type: $kind->documentType());
		$corrections = $kind === IssuedDocumentKind::Invoice ? $this->documents->listCorrections($company->getId(), $document->getId()) : [];
		return InvoiceDto::from($document, $this->clock->today(), $corrections);
	}


	/** Ověření integrity: přepočet content_hash a porovnání s uloženým (null = koncept). */
	public function verifyIntegrity(TenantContext $ctx, int $id, IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): ?bool
	{
		$ctx->requireScope('invoices:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return $this->documents->get($company->getId(), $id, type: $kind->documentType())->verifyIntegrity();
	}


	/** @return list<AuditEntryDto> */
	public function audit(TenantContext $ctx, int $id, IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): array
	{
		$ctx->requireScope('invoices:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$document = $this->documents->get($company->getId(), $id, type: $kind->documentType());
		return $this->audit->history($ctx->accountId, 'document', $document->getId());
	}
}
