<?php

declare(strict_types=1);

namespace App\Application\Recurring;

use App\Application\Invoice\InvoiceListItemDto;
use App\Application\Schema\InputValidator;
use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentFilter;
use App\Model\Document\DocumentRepository;
use App\Model\Document\DocumentType;
use App\Model\Recurring\PeriodPlaceholders;
use App\Model\Recurring\RecurringDocumentRepository;
use App\Model\Shared\Clock;


final class ListRecurringDocumentsQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly RecurringDocumentRepository $templates,
		private readonly DocumentRepository $documents,
		private readonly Clock $clock,
	) {
	}


	/** @return list<RecurringDocumentDto> */
	public function handle(TenantContext $ctx): array
	{
		$ctx->requireScope('invoices:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return array_map(RecurringDocumentDto::from(...), $this->templates->list($company->getId()));
	}


	public function get(TenantContext $ctx, int $id): RecurringDocumentDto
	{
		$ctx->requireScope('invoices:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return RecurringDocumentDto::from($this->templates->get($company->getId(), $id));
	}


	/**
	 * Náhled příštích období: data, den vystavení a první položka po dosazení symbolů.
	 * @param array<mixed> $input RecurringInputs::preview()
	 * @return list<RecurringPeriodDto>
	 */
	public function preview(TenantContext $ctx, int $id, array $input = []): array
	{
		$ctx->requireScope('invoices:read');
		$v = InputValidator::validate(RecurringInputs::preview(), $input);
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$template = $this->templates->get($company->getId(), $id);
		$schedule = $template->schedule();
		$first = $template->getItems()[0]->getName();
		$out = [];
		$remaining = $template->getMaxOccurrences() === null ? PHP_INT_MAX : $template->getMaxOccurrences() - $template->getOccurrences();
		for ($i = $template->getPeriodIndex(), $n = 0; $n < (int) $v['count'] && $remaining > 0; $i++, $n++, $remaining--) {
			[$from, $to] = $schedule->period($i);
			if ($template->getEndsOn() !== null && $from > $template->getEndsOn()) {
				break;
			}
			$out[] = new RecurringPeriodDto($from->format('Y-m-d'), $to->format('Y-m-d'), $schedule->issueOn($i)->format('Y-m-d'), PeriodPlaceholders::render($first, $from, $to));
		}
		return $out;
	}


	/** @return list<InvoiceListItemDto> doklady vystavené ze šablony (nejnovější první) */
	public function documents(TenantContext $ctx, int $id): array
	{
		$ctx->requireScope('invoices:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$template = $this->templates->get($company->getId(), $id);
		$today = $this->clock->today();
		$items = $this->documents->list($company->getId(), new DocumentFilter(types: [DocumentType::Invoice, DocumentType::Proforma], recurringDocumentId: $template->getId()), 1, 100)['items'];
		return array_map(static fn($d) => InvoiceListItemDto::from($d, $today), $items);
	}
}
