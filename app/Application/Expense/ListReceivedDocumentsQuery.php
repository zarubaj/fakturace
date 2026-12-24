<?php

declare(strict_types=1);

namespace App\Application\Expense;

use App\Application\Company\CompanyMapper;
use App\Application\Schema\InputValidator;
use App\Application\Shared\Paginated;
use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentDirection;
use App\Model\Document\DocumentFilter;
use App\Model\Document\DocumentRepository;
use App\Model\Document\DocumentStatus;
use App\Model\Document\DocumentType;
use App\Model\Document\PaymentStatus;
use App\Model\Shared\Clock;


/** Seznam přijatých dokladů s filtrem (typ, stav, úhrada, po splatnosti, rok, kategorie, dodavatel, text). */
final class ListReceivedDocumentsQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly Clock $clock,
	) {
	}


	/**
	 * @param array<mixed> $filter ReceivedInputs::filter()
	 * @return Paginated<ReceivedListItemDto>
	 */
	public function handle(TenantContext $ctx, array $filter = []): Paginated
	{
		$ctx->requireScope('expenses:read');
		$f = InputValidator::validate(ReceivedInputs::filter(), $filter);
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
			direction: DocumentDirection::Received,
			types: isset($f['type']) ? [DocumentType::from(CompanyMapper::str($f['type']))] : [],
			categoryId: isset($f['categoryId']) ? (int) $f['categoryId'] : null,
			contactId: isset($f['contactId']) ? (int) $f['contactId'] : null,
		), $page, $limit);
		$counts = $this->documents->attachmentCounts(array_map(static fn($d) => $d->getId(), $result['items']));
		return new Paginated(
			array_map(static fn($d) => ReceivedListItemDto::from($d, $today, $counts[$d->getId()] ?? 0), $result['items']),
			$result['total'],
			$page,
			$limit,
		);
	}
}
