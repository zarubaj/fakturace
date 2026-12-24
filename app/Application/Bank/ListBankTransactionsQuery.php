<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Company\CompanyMapper;
use App\Application\Schema\InputValidator;
use App\Application\Shared\Formats;
use App\Application\Shared\Paginated;
use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\Payment\BankTransactionFilter;
use App\Model\Payment\BankTransactionRepository;
use App\Model\Payment\MatchStatus;


final class ListBankTransactionsQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly BankTransactionRepository $transactions,
	) {
	}


	/**
	 * @param array<mixed> $filter BankInputs::filter()
	 * @return Paginated<BankTransactionDto>
	 */
	public function handle(TenantContext $ctx, array $filter = []): Paginated
	{
		$ctx->requireScope('bank:read');
		$f = InputValidator::validate(BankInputs::filter(), $filter);
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$page = (int) ($f['page'] ?? 1);
		$limit = (int) ($f['limit'] ?? 25);
		$direction = CompanyMapper::strOrNull($f['direction'] ?? null);
		$result = $this->transactions->list($company->getId(), new BankTransactionFilter(
			bankAccountId: isset($f['bankAccountId']) ? (int) $f['bankAccountId'] : null,
			status: isset($f['status']) ? MatchStatus::from(CompanyMapper::str($f['status'])) : null,
			incoming: $direction === null ? null : $direction === 'in',
			from: isset($f['from']) ? Formats::parseDate(CompanyMapper::str($f['from']), 'from') : null,
			to: isset($f['to']) ? Formats::parseDate(CompanyMapper::str($f['to']), 'to') : null,
			query: CompanyMapper::strOrNull($f['query'] ?? null),
			importId: isset($f['importId']) ? (int) $f['importId'] : null,
		), $page, $limit);
		return new Paginated(array_map(BankTransactionDto::from(...), $result['items']), $result['total'], $page, $limit);
	}
}
