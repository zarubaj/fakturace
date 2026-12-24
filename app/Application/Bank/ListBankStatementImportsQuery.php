<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\Payment\BankTransactionRepository;


final class ListBankStatementImportsQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly BankTransactionRepository $transactions,
		private readonly BankStatementReader $reader,
	) {
	}


	/** @return list<BankStatementImportDto> posledních $limit importů od nejnovějšího */
	public function handle(TenantContext $ctx, int $limit = 50): array
	{
		$ctx->requireScope('bank:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return array_map(BankStatementImportDto::from(...), $this->transactions->listImports($company->getId(), $limit));
	}


	/** @return list<string> podporované formáty výpisů */
	public function formats(): array
	{
		return $this->reader->formats();
	}
}
