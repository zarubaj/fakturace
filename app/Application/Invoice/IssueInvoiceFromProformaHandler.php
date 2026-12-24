<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Mail\ProformaInvoiceMailService;
use App\Application\Company\CompanyMapper;
use App\Application\Pdf\InvoicePdfService;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\Formats;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Account\AccountRepository;
use App\Model\Company\CompanyRepository;
use App\Model\Document\Document;
use App\Model\Document\DocumentCalculator;
use App\Model\Document\DocumentRepository;
use App\Model\Document\DocumentStatus;
use App\Model\Document\DocumentType;
use App\Model\Document\DraftData;
use App\Model\Document\ItemData;
use App\Model\Document\VatMode;
use App\Model\NumberSeries\NumberAllocator;
use App\Model\NumberSeries\NumberSeriesRepository;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/**
 * Faktura z výzvy k úhradě: ručně kdykoli (i po částečné úhradě
 * a před úhradou), automaticky po úplné úhradě (afterPayment, nastavení firmy). Odběratel z aktuálního kontaktu,
 * položky a ceny z výzvy, výchozí řada faktur, datum vystavení = dnes (řada jde po sobě), VS z výzvy, DUZP plátce
 * = datum úhrady (bez úhrady konec období plnění, jinak datum vystavení). Platby výzvy přejdou na fakturu.
 */
final class IssueInvoiceFromProformaHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly AccountRepository $accounts,
		private readonly DocumentRepository $documents,
		private readonly NumberSeriesRepository $series,
		private readonly NumberAllocator $allocator,
		private readonly DocumentCalculator $calculator,
		private readonly InvoicePdfService $pdf,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
		private readonly ProformaInvoiceMailService $mailer,
	) {
	}


	/**
	 * Ruční „Vystavit fakturu“ k výzvě.
	 * @param array<mixed> $input InvoiceInputs::invoiceFromProforma()
	 */
	public function handle(TenantContext $ctx, int $proformaId, array $input = []): InvoiceDto
	{
		$ctx->requireScope('invoices:write');
		$v = InputValidator::validate(InvoiceInputs::invoiceFromProforma(), $input);
		$issueDate = isset($v['issueDate']) ? Formats::parseDate(CompanyMapper::str($v['issueDate']), 'issueDate') : null;
		return $this->transaction->run(function () use ($ctx, $proformaId, $issueDate): InvoiceDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$proforma = $this->documents->get($company->getId(), $proformaId, type: DocumentType::Proforma);
			return InvoiceDto::from($this->issue($ctx, $proforma, $issueDate, auto: false), $this->clock->today());
		});
	}


	/**
	 * Po zápisu platby (ruční i z banky, v transakci volajícího): výzva je nově uhrazená celá → faktura, pokud to firma
	 * chce. Nesplněná podmínka (chybí řada faktur, jiný odběratel podle IČO) platbu neruší – zapíše se do auditu
	 * a výzva zůstane „uhrazená bez faktury“ s upozorněním. Vrací vystavenou fakturu nebo null.
	 */
	public function afterPayment(TenantContext $ctx, Document $document): ?Document
	{
		if (!$document->isProforma() || $document->isSettled() || $document->getStatus() !== DocumentStatus::Issued
			|| !$document->getPaymentStatus()->isSettled() || !$document->getCompany()->isProformaAutoInvoice()) {
			return null;
		}
		$reason = $this->blockingReason($document);
		if ($reason !== null) {
			$this->audit->record($ctx, 'proforma.invoice_failed', 'document', $document->getId(), ['reason' => $reason]);
			return null;
		}
		return $this->issue($ctx, $document, null, auto: true);
	}


	/** důvod, proč k uhrazené výzvě automat fakturu nevystavil (detail výzvy), null = žádná překážka */
	public function blockingReasonFor(TenantContext $ctx, int $proformaId): ?string
	{
		$ctx->requireScope('invoices:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$proforma = $this->documents->get($company->getId(), $proformaId, type: DocumentType::Proforma);
		return $proforma->isSettled() ? null : ($this->blockingReason($proforma) ?? ($company->isProformaAutoInvoice() ? null : 'auto_disabled'));
	}


	/**
	 * Proč automat fakturu nevystaví (null = může): chybí výchozí aktivní řada faktur, odběratel kontaktu má jiné IČO
	 * než na výzvě (jiný subjekt; změna adresy či názvu nevadí).
	 */
	public function blockingReason(Document $proforma): ?string
	{
		$series = $this->series->findDefault($proforma->getCompany()->getId(), DocumentType::Invoice);
		if ($series === null || !$series->isActive()) {
			return 'no_series';
		}
		$contactIco = $proforma->getContact()?->getIco();
		$snapshotIco = $proforma->getCustomer()->ico;
		if ($proforma->getContact() !== null && ($contactIco ?? '') !== ($snapshotIco ?? '')) {
			return 'customer_changed';
		}
		return null;
	}


	private function issue(TenantContext $ctx, Document $proforma, ?\DateTimeImmutable $issueDate, bool $auto): Document
	{
		$this->documents->lock($proforma);
		if ($proforma->isSettled()) {
			throw new DomainError('proforma.already_invoiced', ['number' => (string) $proforma->getRelatedDocument()?->getNumber()]);
		}
		if ($proforma->getStatus() !== DocumentStatus::Issued) {
			throw new DomainError('proforma.invoice.not_issued');
		}
		$company = $proforma->getCompany();
		$series = $this->series->findDefault($company->getId(), DocumentType::Invoice);
		if ($series === null || !$series->isActive()) {
			throw new DomainError('proforma.invoice.no_series');
		}
		$issueDate ??= $this->clock->today();
		$items = [];
		foreach ($proforma->getItems() as $item) {
			// výzva bez DPH (neplátce) → sazba nezadaná: je-li firma k DUZP faktury plátcem, doplní se základní sazba
			$items[] = new ItemData($item->getName(), $item->getQuantity(), $item->getUnitCode(), $item->getUnitPrice(), $item->getCategory(),
				$item->getVatRate(), !$proforma->getVatMode()->hasRates());
		}
		// odběratel z aktuálního kontaktu (apply bere snapshot kontaktu), bez kontaktu snapshot výzvy
		$data = new DraftData(
			contact: $proforma->getContact(),
			customer: $proforma->getCustomer(),
			issueDate: $issueDate,
			dueDate: $issueDate,
			paymentMethod: $proforma->getPaymentMethod(),
			bankAccount: $proforma->getBankAccount(),
			numberSeries: $series,
			variableSymbol: $proforma->getVariableSymbol(),
			constantSymbol: $proforma->getConstantSymbol(),
			specificSymbol: $proforma->getSpecificSymbol(),
			noteBefore: $proforma->getNoteBefore(),
			noteFooter: $proforma->getNoteFooter(),
			items: $items,
			category: $proforma->getCategory(),
			currency: $proforma->getCurrency(),
			exchangeRate: $proforma->isForeignCurrency() ? $proforma->getExchangeRate() : null,
			periodFrom: $proforma->getPeriodFrom(),
			periodTo: $proforma->getPeriodTo(),
			// režim výzvy plátce se převezme, pokud ho stav k DUZP faktury dovolí (jinak výchozí podle stavu)
			vatMode: $proforma->getVatMode() === VatMode::None ? null : $proforma->getVatMode(),
			exemptionReason: $proforma->getExemptionReason(),
		);
		$user = $ctx->userId === null ? null : $this->accounts->getUser($ctx->userId);
		$invoice = new Document($company, DocumentType::Invoice, $user, $data, $this->calculator);
		$invoice->linkProforma($proforma);
		$invoice->updateTags($proforma->getTags());
		$this->documents->add($invoice);
		$this->transaction->flush();

		$number = $this->allocator->allocate($series, $issueDate, null);
		$now = $this->clock->now();
		$invoice->issue($number, $user, $now, InvoicePdfService::TemplateVersion, $this->calculator, $this->taxableSupplyDate($proforma, $issueDate));
		$paid = (string) $proforma->getPaidAmount()->getAmount();
		$proforma->settleWith($invoice, $now);
		$invoice->attachPdf($this->pdf->store($invoice));
		$this->transaction->flush();

		$this->audit->record($ctx, 'document.issued', 'document', $invoice->getId(), [
			'number' => $number->number,
			'variableSymbol' => $invoice->getVariableSymbol(),
			'total' => (string) $invoice->getTotal()->getAmount(),
			'contentHash' => $invoice->getContentHash(),
			'proformaId' => $proforma->getId(),
			'proformaNumber' => $proforma->getNumber(),
		]);
		$this->audit->record($ctx, 'proforma.invoice_issued', 'document', $proforma->getId(), [
			'invoiceId' => $invoice->getId(),
			'invoiceNumber' => $number->number,
			'paidAmount' => $paid,
			'automatic' => $auto,
		]);
		if ($auto && $company->isProformaAutoSendInvoice()) {
			$this->mailer->queue($invoice->getId()); // odešle volající služba po commitu
		}
		return $invoice;
	}


	/**
	 * DUZP faktury u plátce DPH: plnění přijetím úplaty = den úhrady, která výzvu doplatila (uhrazená výzva), nebo
	 * první úhrady (ruční vystavení po částečné úhradě); bez úhrady konec období plnění, jinak datum vystavení.
	 * Rozhoduje stav registrace k tomuto dni: úplata přijatá
	 * před začátkem plátcovství = doklad neplátce. Neplátce: null = datum vystavení.
	 */
	private function taxableSupplyDate(Document $proforma, \DateTimeImmutable $issueDate): ?\DateTimeImmutable
	{
		$dates = array_map(static fn($p) => $p->getPaidOn(), $proforma->getPayments());
		$day = $dates !== []
			? ($proforma->getPaymentStatus()->isSettled() ? max($dates) : min($dates))
			: ($proforma->getPeriodTo() ?? $issueDate);
		$company = $proforma->getCompany();
		// i úplata přijatá ještě jako neplátce s vystavením už v plátcovství: DUZP = den úhrady → doklad neplátce
		return $company->vatStatusAt($day)->isPayer() || $company->vatStatusAt($issueDate)->isPayer() ? $day : null;
	}

}
