<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Shared\Formats;
use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentFilter;
use App\Model\Document\DocumentRepository;
use App\Model\Shared\Clock;


/** Přehled: vystaveno za rok, nezaplaceno, po splatnosti; posledních 10 faktur. */
final class DashboardQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly Clock $clock,
	) {
	}


	/** @return array{year: int, currency: string, issued: string, unpaid: string, overdue: string, unsent: int, recent: list<InvoiceListItemDto>, awaitingInvoice: int, pendingInvoiceEmails: int} */
	public function handle(TenantContext $ctx): array
	{
		$ctx->requireScope('invoices:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$today = $this->clock->today();
		$year = (int) $today->format('Y');
		$stats = $this->documents->stats($company->getId(), $company->getDefaultCurrency(), $year, $today);
		$recent = $this->documents->list($company->getId(), new DocumentFilter, 1, 10)['items'];
		return [
			'year' => $year,
			'currency' => $company->getDefaultCurrency(),
			'issued' => Formats::amount($stats['issued']),
			'unpaid' => Formats::amount($stats['unpaid']),
			'overdue' => Formats::amount($stats['overdue']),
			'unsent' => $stats['unsent'],
			'recent' => array_map(static fn($d) => InvoiceListItemDto::from($d, $today), $recent),
			// provozní upozornění, ne report: uhrazené výzvy k úhradě, ke kterým chybí faktura
			'awaitingInvoice' => count($this->documents->listAwaitingInvoice($company->getId())),
			// faktury z výzev čekající na automatické odeslání (limit, chyba SMTP) – jen se zapnutým odesíláním
			'pendingInvoiceEmails' => $company->isProformaAutoSendInvoice() ? count($this->documents->listUnsentFromProforma($company->getId(), 1000)) : 0,
		];
	}
}
