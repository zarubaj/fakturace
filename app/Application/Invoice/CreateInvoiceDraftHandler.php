<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Account\AccountRepository;
use App\Model\Company\CompanyRepository;
use App\Model\Document\Document;
use App\Model\Document\DocumentCalculator;
use App\Model\Document\DocumentRepository;
use App\Model\Shared\Clock;


/** – → draft: bez čísla, odběratel z kontaktu nebo inline. */
final class CreateInvoiceDraftHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly AccountRepository $accounts,
		private readonly DocumentRepository $documents,
		private readonly InvoiceDraftMapper $mapper,
		private readonly DocumentCalculator $calculator,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	/** @param array<mixed> $input InvoiceInputs::invoice() */
	public function handle(TenantContext $ctx, array $input, IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): InvoiceDto
	{
		$ctx->requireScope('invoices:write');
		return $this->transaction->run(function () use ($ctx, $kind, $input): InvoiceDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$data = $this->mapper->map($ctx, $company, $input, $kind->documentType());
			$user = $ctx->userId === null ? null : $this->accounts->getUser($ctx->userId);
			$document = new Document($company, $kind->documentType(), $user, $data, $this->calculator);
			$this->documents->add($document);
			$this->transaction->flush();
			$this->audit->record($ctx, 'document.draft_created', 'document', $document->getId(), ['total' => (string) $document->getTotal()->getAmount()]);
			return InvoiceDto::from($document, $this->clock->today());
		});
	}
}
