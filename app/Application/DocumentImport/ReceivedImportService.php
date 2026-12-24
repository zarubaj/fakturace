<?php

declare(strict_types=1);

namespace App\Application\DocumentImport;

use App\Application\Currency\Currencies;
use App\Application\Currency\ExchangeRates;
use App\Application\Expense\RecordReceivedDocumentHandler;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Account\User;
use App\Model\Contact\Contact;
use App\Model\Contact\ContactRepository;
use App\Model\Document\Document;
use App\Model\Document\DocumentCalculator;
use App\Model\Document\DocumentRepository;
use App\Model\Document\DocumentType;
use App\Model\Document\ItemData;
use App\Model\Document\ReceivedData;
use App\Model\DocumentImport\ParsedDocument;
use App\Model\DocumentImport\ParsedDocumentKind;
use App\Model\File\StoredFile;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;
use App\Model\Shared\Rounding;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Brick\Money\Money;


/**
 * Import přijatých faktur (ISDOC se směrem received): odběratel ve
 * zdroji = naše firma, dodavatel = kontakt podle IČO (případně nový), položky se sazbami DPH, doklad se rovnou
 * zaeviduje do řady PF a původní soubor je jeho příloha. Částka k úhradě ze zdroje se uloží jako „celkem podle
 * dokladu“ – rozdíl v zaokrouhlení DPH import nezastaví, jen ho detail ukáže.
 */
final class ReceivedImportService
{
	public function __construct(
		private readonly ContactRepository $contacts,
		private readonly DocumentRepository $documents,
		private readonly DocumentCalculator $calculator,
		private readonly ExchangeRates $rates,
		private readonly RecordReceivedDocumentHandler $recorder,
		private readonly Transaction $transaction,
		private readonly Clock $clock,
	) {
	}


	/** @throws DomainError */
	public function plan(ImportContext $context, SourceDocument $source, ParsedDocument $d): ImportPlan
	{
		$company = $context->company;
		if ($d->kind !== ParsedDocumentKind::Invoice) {
			throw new DomainError(match ($d->kind) {
				ParsedDocumentKind::CreditNote => 'import.document.kind_credit_note',
				ParsedDocumentKind::DebitNote => 'import.document.kind_debit_note',
				ParsedDocumentKind::Proforma => 'import.document.kind_proforma',
				ParsedDocumentKind::TaxDocument => 'import.document.kind_tax_document',
				default => 'import.document.kind_other',
			});
		}
		$number = trim($d->number);
		if ($number === '' || mb_strlen($number) > 50) {
			throw new DomainError('import.document.number_invalid', ['number' => $number]);
		}
		if (!ImportDocumentsHandler::isCompany($company, $d->customer)) {
			throw new DomainError('import.document.customer_mismatch', ['name' => $d->customer->name, 'ico' => $d->customer->ico ?? '–']);
		}
		if (!in_array($d->currency, Currencies::Supported, true)) {
			throw new DomainError('import.document.currency', ['currency' => $d->currency, 'company' => implode(', ', Currencies::Supported)]);
		}
		if (!$d->deposits->isZero()) {
			throw new DomainError('import.document.deposits_unsupported');
		}
		if (trim($d->supplier->name) === '') {
			throw new DomainError('received.no_supplier');
		}
		if ($d->lines === []) {
			throw new DomainError('invoice.issue.no_items');
		}
		$items = [];
		foreach ($d->lines as $index => $line) {
			$name = mb_substr(trim($line->name), 0, 255);
			if ($name === '') {
				throw new DomainError('import.document.line_name', ['line' => $index + 1]);
			}
			if ($line->quantity->strippedOfTrailingZeros()->getScale() > 3 || $line->quantity->abs()->isGreaterThanOrEqualTo(1_000_000_000)) {
				throw new DomainError('import.document.line_quantity', ['line' => $index + 1, 'quantity' => (string) $line->quantity]);
			}
			try {
				$unitPrice = Money::of($line->unitPrice->toScale(2, RoundingMode::HalfUp), $d->currency);
			} catch (MathException) {
				throw new DomainError('import.document.line_precision', ['line' => $index + 1, 'price' => (string) $line->unitPrice]);
			}
			$items[] = new ItemData($name, $line->quantity, mb_substr($line->unit, 0, 10), $unitPrice, null, $d->vatApplicable ? $line->vatRate : null);
		}
		$rounding = $d->rounding->isZero() ? Rounding::None : Rounding::WholeCurrency;
		$payable = Money::of($d->payable->toScale(2, RoundingMode::HalfUp), $d->currency);
		if (!$payable->isPositive()) {
			throw new DomainError('invoice.issue.total_not_positive');
		}
		$dueDate = $d->payment->dueDate ?? $d->issueDate;
		if ($dueDate < $d->issueDate) {
			throw new DomainError('invoice.issue.due_before_issue');
		}
		$contact = $this->contacts->findByIcoOrName($company->getAccountId(), $d->supplier->ico, $d->supplier->name);
		$newContactKey = $contact === null && $context->createContacts ? ($d->supplier->ico ?? mb_strtolower(trim($d->supplier->name))) : null;
		return new ImportPlan(
			source: $source,
			document: $d,
			number: $number,
			variableSymbol: ImportDocumentsHandler::symbol($d->payment->variableSymbol) ?? '',
			dueDate: $dueDate,
			items: $items,
			rounding: $rounding,
			total: $payable,
			contact: $contact,
			newContact: $newContactKey === null ? null : ImportDocumentsHandler::contactData($d->supplier),
			newContactKey: $newContactKey,
			numberSeries: $context->receivedSeries,
			paymentMethod: ImportDocumentsHandler::paymentMethod($context->paymentMethods, $d),
			bankAccount: null,
		);
	}


	public function persist(TenantContext $ctx, ImportPlan $plan, ?Contact $contact, StoredFile $sourceFile, ?User $user): Document
	{
		$d = $plan->document;
		$company = $plan->numberSeries?->getCompany() ?? throw new DomainError('invoice.issue.no_series');
		$supplierBank = ImportDocumentsHandler::bankSnapshot($d);
		if ($contact !== null && $supplierBank->accountNumber !== null && $supplierBank->bankCode !== null) {
			$contact->learnBankAccount($supplierBank->accountNumber, $supplierBank->bankCode);
		}
		$taxableSupplyDate = $d->taxableSupplyDate ?? $d->issueDate;
		$document = new Document($company, DocumentType::Invoice, $user, new ReceivedData(
			contact: $contact,
			supplier: ImportDocumentsHandler::snapshot($d->supplier),
			supplierNumber: $plan->number,
			issueDate: $d->issueDate,
			taxableSupplyDate: $taxableSupplyDate,
			receivedAt: max($this->clock->today(), $taxableSupplyDate, $d->issueDate),
			dueDate: $plan->dueDate,
			paymentMethod: $plan->paymentMethod,
			supplierBank: $supplierBank,
			numberSeries: $plan->numberSeries,
			variableSymbol: $plan->variableSymbol !== '' ? $plan->variableSymbol : null,
			constantSymbol: ImportDocumentsHandler::symbol($d->payment->constantSymbol),
			specificSymbol: ImportDocumentsHandler::symbol($d->payment->specificSymbol),
			items: $plan->items,
			category: $company->getDefaultExpenseCategory(),
			declaredTotal: $plan->total,
			currency: $d->currency,
			exchangeRate: $d->currency === 'CZK' ? null : $this->rates->rate($d->currency, $taxableSupplyDate),
			note: $d->note,
		), $this->calculator);
		$this->documents->add($document);
		$this->transaction->flush();
		$document->addAttachment($sourceFile, $user);
		$this->recorder->recordDocument($ctx, $document);
		return $document;
	}
}
