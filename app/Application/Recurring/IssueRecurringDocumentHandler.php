<?php

declare(strict_types=1);

namespace App\Application\Recurring;

use App\Application\Invoice\InvoiceDraftMapper;
use App\Application\Invoice\InvoiceDto;
use App\Application\Invoice\IssuedDocumentKind;
use App\Application\Invoice\IssueInvoiceHandler;
use App\Application\Mail\ProformaInvoiceMailService;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Account\AccountRepository;
use App\Model\Company\CompanyRepository;
use App\Model\Document\Document;
use App\Model\Document\DocumentCalculator;
use App\Model\Document\DocumentRepository;
use App\Model\Document\DocumentType;
use App\Model\Recurring\PeriodPlaceholders;
use App\Model\Recurring\RecurringDocument;
use App\Model\Recurring\RecurringDocumentRepository;
use App\Model\Recurring\RecurringIssueMode;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/**
 * Doklad za příští období šablony: koncept z aktuálního kontaktu a položek šablony se symboly
 * období, období plnění, datum vystavení = den běhu, splatnost podle šablony; podle režimu jen koncept, vystavení,
 * nebo vystavení a odeslání (e-mail až po commitu, s limity). DUZP faktury: neplátce datum vystavení, plátce konec
 * období. Šablona se posune o období; jedno období = nejvýš jeden doklad (zámek šablony + unikátní index).
 */
final class IssueRecurringDocumentHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly AccountRepository $accounts,
		private readonly RecurringDocumentRepository $templates,
		private readonly DocumentRepository $documents,
		private readonly InvoiceDraftMapper $mapper,
		private readonly DocumentCalculator $calculator,
		private readonly IssueInvoiceHandler $issue,
		private readonly ProformaInvoiceMailService $mail,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	/** „Vystavit nyní“: doklad za příští období mimo plán */
	public function handle(TenantContext $ctx, int $id): InvoiceDto
	{
		$ctx->requireScope('invoices:write');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$template = $this->templates->get($company->getId(), $id);
		$document = $this->issueNext($ctx, $template);
		return InvoiceDto::from($document, $this->clock->today());
	}


	/**
	 * Vystaví doklad za příští období (vlastní transakce; volá i plánovač). Chyba (neaktivní kontakt, chybí řada…)
	 * vyletí jako DomainError a šablona se neposune.
	 */
	public function issueNext(TenantContext $ctx, RecurringDocument $template): Document
	{
		$document = $this->transaction->run(function () use ($ctx, $template): Document {
			$this->templates->lock($template);
			$period = $template->nextPeriod() ?? throw new DomainError('recurring.finished');
			[$from, $to] = $period;
			if (!$template->getContact()->isActive()) {
				throw new DomainError('recurring.contact_inactive', ['name' => $template->getContact()->getName()]);
			}
			$company = $template->getCompany();
			$today = $this->clock->today();
			$items = [];
			foreach ($template->getItems() as $item) {
				$items[] = [
					'name' => PeriodPlaceholders::render($item->getName(), $from, $to),
					'quantity' => (string) $item->getQuantity(),
					'unit' => $item->getUnitCode(),
					'unitPrice' => (string) $item->getUnitPrice(),
					'categoryId' => $item->getCategory()?->getId(),
					'vatRate' => $item->getVatRate(),
				];
			}
			$data = $this->mapper->map($ctx, $company, [
				'contactId' => $template->getContact()->getId(),
				'issueDate' => $today->format('Y-m-d'),
				'dueDate' => $today->modify('+' . $template->getDueDays() . ' days')->format('Y-m-d'),
				'paymentMethodId' => $template->getPaymentMethod()?->getId(),
				'bankAccountId' => $template->getBankAccount()?->getId(),
				'seriesId' => $template->getNumberSeries()?->getId(),
				'constantSymbol' => $template->getConstantSymbol(),
				'specificSymbol' => $template->getSpecificSymbol(),
				'noteBefore' => PeriodPlaceholders::render($template->getNoteBefore(), $from, $to),
				'noteFooter' => PeriodPlaceholders::render($template->getNoteFooter(), $from, $to),
				'categoryId' => $template->getCategory()?->getId(),
				'currency' => $template->getCurrency(),
				'vatMode' => $template->getVatMode()?->value,
				'periodFrom' => $from->format('Y-m-d'),
				'periodTo' => $to->format('Y-m-d'),
				'items' => $items,
			], $template->getOutputType());
			if ($data->numberSeries === null || !$data->numberSeries->isActive()) {
				throw new DomainError('recurring.no_series');
			}
			$user = $ctx->userId === null ? null : $this->accounts->getUser($ctx->userId);
			$document = new Document($company, $template->getOutputType(), $user, $data, $this->calculator);
			$document->linkRecurring($template);
			$document->updateTags($template->getTags());
			$this->documents->add($document);
			$this->transaction->flush();
			if ($template->getIssueMode() !== RecurringIssueMode::Draft) {
				// DUZP podle výchozích pravidel dokladu: u plátce konec období, nejpozději datum vystavení
				$this->issue->handle($ctx, $document->getId(), null, self::kind($template));
			}
			$template->markIssued($this->clock->now());
			$this->audit->record($ctx, 'recurring.document_issued', 'recurring_document', $template->getId(), [
				'documentId' => $document->getId(),
				'number' => $document->getNumber(),
				'periodFrom' => $from->format('Y-m-d'),
				'periodTo' => $to->format('Y-m-d'),
				'mode' => $template->getIssueMode()->value,
			]);
			return $document;
		});
		if ($template->getIssueMode() === RecurringIssueMode::IssueAndSend) {
			$this->mail->sendDocument($ctx, $document->getId(), self::kind($template));
		}
		return $document;
	}


	private static function kind(RecurringDocument $template): IssuedDocumentKind
	{
		return $template->getOutputType() === DocumentType::Proforma ? IssuedDocumentKind::PaymentRequest : IssuedDocumentKind::Invoice;
	}
}
