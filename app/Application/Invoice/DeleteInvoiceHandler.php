<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentRepository;
use App\Model\NumberSeries\NumberAllocator;
use App\Model\Payment\BankTransactionRepository;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/**
 * Smazání faktury: koncept se smaže fyzicky; vystavená neodeslaná faktura bez plateb se smaže „měkce“
 * (Document::softDelete – řádek a PDF zůstávají pro audit, v seznamech není) a její číslo se vrátí do řady,
 * pokud je poslední v období (NumberAllocator::release), takže další faktura ho dostane znovu.
 * Zamčený (odeslaný) nebo stornovaný doklad smazat nejde.
 */
final class DeleteInvoiceHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly NumberAllocator $allocator,
		private readonly BankTransactionRepository $transactions,
		private readonly CancelInvoiceHandler $cancel,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	public function handle(TenantContext $ctx, int $id, IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): void
	{
		$ctx->requireScope('invoices:write');
		$this->transaction->run(function () use ($ctx, $kind, $id): void {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$document = $this->documents->get($company->getId(), $id, type: $kind->documentType());
			if ($document->isDraft()) {
				$this->audit->record($ctx, 'document.draft_deleted', 'document', $id, [
					'customer' => $document->getCustomer()->name,
					'total' => (string) $document->getTotal()->getAmount(),
				]);
				$this->documents->remove($document);
				return;
			}
			$series = $document->getNumberSeries() ?? throw new DomainError('invoice.delete.not_last', ['number' => (string) $document->getNumber()]);
			// výzva: čeká-li na její VS nespárovaná platba, uvolněný VS by ji později přisoudil jinému dokladu
			if ($document->isProforma() && $document->getSentAt() !== null) {
				throw new DomainError('proforma.delete.sent');
			}
			$vs = $document->getVariableSymbol();
			if ($document->isProforma() && $vs !== null && $this->transactions->hasUnmatchedIncoming($company->getId(), $vs)) {
				throw new DomainError('proforma.delete.pending_transaction', ['variableSymbol' => $vs]);
			}
			$payload = [
				'number' => $document->getNumber(),
				'variableSymbol' => $document->getVariableSymbol(),
				'customer' => $document->getCustomer()->name,
				'total' => (string) $document->getTotal()->getAmount(),
				'contentHash' => $document->getContentHash(),
				'pdfFileId' => $document->getPdfFile()?->getId(),
			];
			$number = $document->softDelete($this->clock->now());
			$this->cancel->reopenProforma($ctx, $document);
			$this->allocator->release($series, $document->getIssueDate(), $number);
			$this->audit->record($ctx, 'document.deleted', 'document', $id, $payload);
		});
	}
}
