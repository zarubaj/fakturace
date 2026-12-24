<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Company\CompanyMapper;
use App\Application\Schema\InputValidator;
use App\Application\Shared\Paginated;
use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentFilter;
use App\Model\Document\DocumentRepository;
use App\Model\Document\DocumentStatus;
use App\Model\Document\PaymentStatus;
use App\Model\Document\VatMode;
use App\Model\Shared\Clock;


final class ListInvoicesQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly Clock $clock,
	) {
	}


	/**
	 * @param array<mixed> $filter InvoiceInputs::filter()
	 * @return Paginated<InvoiceListItemDto>
	 */
	public function handle(TenantContext $ctx, array $filter = [], IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): Paginated
	{
		$ctx->requireScope('invoices:read');
		$f = InputValidator::validate(InvoiceInputs::filter(), $filter);
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$today = $this->clock->today();
		$page = (int) ($f['page'] ?? 1);
		$limit = (int) ($f['limit'] ?? 25);
		$result = $this->documents->list($company->getId(), new DocumentFilter(
			status: isset($f['status']) ? DocumentStatus::from(CompanyMapper::str($f['status'])) : null,
			paymentStatus: isset($f['paymentStatus']) ? PaymentStatus::from(CompanyMapper::str($f['paymentStatus'])) : null,
			year: isset($f['year']) ? (int) $f['year'] : null,
			query: CompanyMapper::strOrNull($f['query'] ?? null),
			overdueAt: ($f['overdue'] ?? false) === true ? $today : null,
			sent: isset($f['sent']) ? (bool) $f['sent'] : null,
			types: [$kind->documentType()],
			settled: isset($f['settled']) ? (bool) $f['settled'] : null,
			vatMode: isset($f['vatMode']) ? VatMode::from(CompanyMapper::str($f['vatMode'])) : null,
		), $page, $limit);
		return new Paginated(
			array_map(static fn($d) => InvoiceListItemDto::from($d, $today), $result['items']),
			$result['total'],
			$page,
			$limit,
		);
	}
}
