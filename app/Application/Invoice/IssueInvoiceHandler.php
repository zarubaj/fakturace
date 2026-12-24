<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Pdf\InvoicePdfService;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Account\AccountRepository;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentCalculator;
use App\Model\Document\DocumentRepository;
use App\Model\NumberSeries\NumberAllocator;
use App\Model\Shared\Clock;


/**
 * draft → issued v jedné transakci: kontrola náležitostí, přidělení čísla a VS (zámek čítače řady),
 * snapshoty stran, součty, content_hash, vygenerování a uložení PDF. Selhání čehokoli = rollback,
 * číslo se nespotřebuje.
 */
final class IssueInvoiceHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly AccountRepository $accounts,
		private readonly DocumentRepository $documents,
		private readonly NumberAllocator $allocator,
		private readonly DocumentCalculator $calculator,
		private readonly InvoicePdfService $pdf,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	/** @param \DateTimeImmutable|null $taxableSupplyDate DUZP jinak než datum vystavení (pravidelná faktura plátce = konec období) */
	public function handle(TenantContext $ctx, int $id, ?string $manualNumber = null, IssuedDocumentKind $kind = IssuedDocumentKind::Invoice, ?\DateTimeImmutable $taxableSupplyDate = null): InvoiceDto
	{
		$ctx->requireScope('invoices:write');
		return $this->transaction->run(function () use ($ctx, $kind, $id, $manualNumber, $taxableSupplyDate): InvoiceDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$document = $this->documents->get($company->getId(), $id, type: $kind->documentType());
			$document->assertIssuable();
			$series = $document->getNumberSeries();
			\assert($series !== null);

			$number = $this->allocator->allocate($series, $document->getIssueDate(), $manualNumber);
			$user = $ctx->userId === null ? null : $this->accounts->getUser($ctx->userId);
			$document->issue($number, $user, $this->clock->now(), InvoicePdfService::TemplateVersion, $this->calculator, $taxableSupplyDate);
			$document->attachPdf($this->pdf->store($document));

			$this->audit->record($ctx, 'document.issued', 'document', $id, [
				'number' => $number->number,
				'variableSymbol' => $document->getVariableSymbol(),
				'total' => (string) $document->getTotal()->getAmount(),
				'contentHash' => $document->getContentHash(),
				'manualNumber' => $manualNumber !== null && $manualNumber !== '',
			]);
			$this->transaction->flush();
			return InvoiceDto::from($document, $this->clock->today());
		});
	}
}
