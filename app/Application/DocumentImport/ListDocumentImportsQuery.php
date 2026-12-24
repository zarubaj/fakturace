<?php

declare(strict_types=1);

namespace App\Application\DocumentImport;

use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\DocumentImport\DocumentImportRepository;


final class ListDocumentImportsQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentImportRepository $imports,
		private readonly DocumentSourceReader $reader,
	) {
	}


	/** @return list<DocumentImportDto> posledních $limit dávek od nejnovější */
	public function handle(TenantContext $ctx, int $limit = 50): array
	{
		$ctx->requireScope('invoices:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return array_map(DocumentImportDto::from(...), $this->imports->list($company->getId(), $limit));
	}


	/** @return list<string> podporované formáty dokladů */
	public function formats(): array
	{
		return $this->reader->formats();
	}
}
