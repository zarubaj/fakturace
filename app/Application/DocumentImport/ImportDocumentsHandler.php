<?php

declare(strict_types=1);

namespace App\Application\DocumentImport;

use App\Application\Company\CompanyMapper;
use App\Application\Pdf\InvoicePdfService;
use App\Application\Pdf\StoredFileRepository;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\Formats;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Account\AccountRepository;
use App\Model\Account\User;
use App\Model\Company\BankAccount;
use App\Model\Company\Company;
use App\Model\Company\CompanyRepository;
use App\Model\Company\PaymentMethod;
use App\Model\Company\PaymentMethodCode;
use App\Model\Contact\Contact;
use App\Model\Contact\ContactData;
use App\Model\Contact\ContactRepository;
use App\Model\Document\Document;
use App\Model\Document\DocumentCalculator;
use App\Model\Document\DocumentDirection;
use App\Model\Document\DocumentRepository;
use App\Model\Document\DocumentType;
use App\Model\Document\DraftData;
use App\Model\Document\ImportedIssue;
use App\Model\Document\ItemData;
use App\Model\Document\VatMode;
use App\Model\DocumentImport\DocumentImport;
use App\Model\DocumentImport\DocumentImportRepository;
use App\Model\DocumentImport\ImportDirection;
use App\Model\DocumentImport\ParsedDocument;
use App\Model\DocumentImport\ParsedDocumentKind;
use App\Model\DocumentImport\ParsedParty;
use App\Model\DocumentImport\SourceFile;
use App\Model\File\FileKind;
use App\Model\File\FileStorage;
use App\Model\File\StoredFile;
use App\Model\Mail\DocumentDelivery;
use App\Model\Mail\MailRepository;
use App\Model\NumberSeries\NumberAllocator;
use App\Model\NumberSeries\NumberFormat;
use App\Model\NumberSeries\NumberSeries;
use App\Model\NumberSeries\NumberSeriesRepository;
use App\Model\Shared\Address;
use App\Model\Shared\BankSnapshot;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;
use App\Model\Shared\PartySnapshot;
use App\Model\Shared\Rounding;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Brick\Money\Money;


/**
 * Import (migrace) vydaných faktur z jiného systému: soubory → registr formátů → kontrola každého dokladu →
 * u náhledu (dryRun) jen výsledek, jinak v jedné transakci dávka importu, kontakty, původní soubory a doklady.
 *
 * Doklad se založí jako koncept a hned „vystaví“ s původním číslem (Document::issueImported) – platí tedy
 * neměnnost, hash obsahu i trigger na položkách jako u dokladu vystaveného v aplikaci. Číslo, které firma už má,
 * je duplicita (opakovaný import je bezpečný). Chyba jednoho dokladu nezastaví ostatní.
 *
 * Směr: issued = dodavatel ve zdroji musí být firma. Přijaté faktury (odběratel = firma) zatím nemají model.
 */
final class ImportDocumentsHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly AccountRepository $accounts,
		private readonly ContactRepository $contacts,
		private readonly DocumentRepository $documents,
		private readonly DocumentImportRepository $imports,
		private readonly NumberSeriesRepository $series,
		private readonly NumberAllocator $allocator,
		private readonly DocumentCalculator $calculator,
		private readonly DocumentSourceReader $reader,
		private readonly FileStorage $storage,
		private readonly StoredFileRepository $files,
		private readonly MailRepository $mail,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
		private readonly ReceivedImportService $received,
	) {
	}


	/** @param array<mixed> $input ImportInputs::import() */
	public function handle(TenantContext $ctx, array $input): DocumentImportResultDto
	{
		$v = InputValidator::validate(ImportInputs::import($this->reader->formats()), $input);
		$ctx->requireScope(($v['direction'] ?? 'issued') === 'received' ? 'expenses:write' : 'invoices:write');
		$files = [];
		foreach ((array) $v['files'] as $index => $file) {
			$file = (array) $file;
			$content = base64_decode(CompanyMapper::str($file['content']), true);
			if ($content === false) {
				throw ValidationFailed::field("files.$index.content", 'base64');
			}
			if (trim($content) === '') {
				throw ValidationFailed::field("files.$index.content", 'import.empty', ['file' => CompanyMapper::str($file['filename'])]);
			}
			$files[] = new SourceFile(basename(str_replace('\\', '/', CompanyMapper::str($file['filename']))), $content);
		}
		$direction = ImportDirection::from(CompanyMapper::str($v['direction']));
		$dryRun = (bool) $v['dryRun'];
		$createContacts = (bool) $v['createContacts'];
		try {
			$sources = $this->reader->read($files, CompanyMapper::strOrNull($v['format'] ?? null));
		} catch (DomainError $e) {
			throw ValidationFailed::field('format', $e->errorCode, $e->params);
		}

		$run = function () use ($ctx, $files, $sources, $direction, $dryRun, $createContacts): DocumentImportResultDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$context = new ImportContext(
				$company,
				$this->series->list($company->getId(), DocumentType::Invoice, onlyActive: true),
				$this->companies->listPaymentMethods($company->getId(), onlyActive: true),
				$this->companies->listBankAccounts($company->getId()),
				$createContacts,
				$this->series->findDefault($company->getId(), DocumentType::Invoice, DocumentDirection::Received),
			);
			$received = $direction === ImportDirection::Received;
			// duplicita: vydané podle čísla dokladu, přijaté podle IČO dodavatele + čísla dodavatele
			$key = static fn(ParsedDocument $d): string => $received ? ($d->supplier->ico ?? '') . '|' . trim($d->number) : $d->number;
			$numbers = array_values(array_unique(array_map(static fn(SourceDocument $s) => $s->document->number ?? '', $sources)));
			$numbers = array_values(array_filter($numbers, static fn($n) => $n !== ''));
			$existing = array_flip($received
				? $this->imports->existingSupplierNumbers($company->getId(), $numbers)
				: $this->imports->existingNumbers($company->getId(), $numbers));

			/** @var list<ImportedDocumentDto> $results */
			$results = [];
			/** @var array<int, ImportPlan> $plans index výsledku → plán */
			$plans = [];
			foreach ($sources as $source) {
				$document = $source->document;
				if ($document === null) {
					$results[] = new ImportedDocumentDto($source->filename, ImportedDocumentDto::Error, errorCode: $source->errorCode, errorParams: $source->errorParams);
					continue;
				}
				$summary = $this->summary($source, $document, $received);
				if (isset($existing[$key($document)])) {
					$results[] = $summary->withStatus(ImportedDocumentDto::Duplicate);
					continue;
				}
				try {
					$plan = $received ? $this->received->plan($context, $source, $document) : $this->plan($context, $direction, $source, $document);
				} catch (DomainError $e) {
					$results[] = new ImportedDocumentDto(
						$summary->filename, ImportedDocumentDto::Error, $summary->number, $summary->issueDate, $summary->dueDate,
						$summary->customerName, $summary->customerIco, $summary->total, $summary->currency,
						errorCode: $e->errorCode, errorParams: $e->params,
					);
					continue;
				}
				$existing[$key($document)] = true; // stejné číslo dál v dávce = duplicita
				$plans[count($results)] = $plan;
				$results[] = new ImportedDocumentDto(
					$summary->filename, ImportedDocumentDto::Ready, $summary->number, $summary->issueDate, Formats::date($plan->dueDate),
					$summary->customerName, $summary->customerIco, (string) $plan->total->getAmount(), $summary->currency,
					$plan->contact !== null ? 'existing' : ($plan->newContact !== null ? 'new' : null),
					$plan->numberSeries?->getName(),
				);
			}
			$newContacts = count(array_unique(array_filter(array_map(static fn(ImportPlan $p) => $p->newContactKey, $plans))));
			if ($dryRun || $plans === []) {
				return DocumentImportResultDto::of(null, $dryRun, $direction->value, $results, $dryRun ? $newContacts : 0);
			}

			$user = $ctx->userId === null ? null : $this->accounts->getUser($ctx->userId);
			$formats = array_values(array_unique(array_map(static fn(ImportPlan $p) => $p->document->format, $plans)));
			$import = new DocumentImport($company, $direction, count($formats) === 1 ? $formats[0] : 'mixed', self::filenames($files), $user);
			$this->imports->add($import);
			$this->transaction->flush();

			/** @var array<string, Contact> $created */
			$created = [];
			/** @var array<string, StoredFile> $stored */
			$stored = [];
			foreach ($plans as $index => $plan) {
				$document = $received
					? $this->persistReceived($ctx, $company, $import, $plan, $user, $created, $stored)
					: $this->persist($ctx, $company, $import, $plan, $user, $created, $stored);
				$results[$index] = $results[$index]->withStatus(ImportedDocumentDto::Imported, $document->getId());
			}
			$result = DocumentImportResultDto::of($import->getId(), false, $direction->value, array_values($results), count($created));
			$import->count(count($results), $result->importedCount, $result->duplicateCount, $result->failedCount);
			$this->transaction->flush();
			$this->audit->record($ctx, 'document_import.created', 'document_import', $import->getId(), [
				'direction' => $direction->value,
				'format' => $import->getFormat(),
				'imported' => $result->importedCount,
				'duplicates' => $result->duplicateCount,
				'failed' => $result->failedCount,
				'newContacts' => count($created),
			]);
			return $result;
		};
		return $dryRun ? $run() : $this->transaction->run($run);
	}


	/**
	 * Kontrola a převod jednoho dokladu bez zápisu do DB. Výpočet součtů je stejný jako při vystavení
	 * (DocumentCalculator) a musí dát částku zdroje – jinak by importovaný doklad neodpovídal originálu.
	 * @throws DomainError
	 */
	private function plan(ImportContext $context, ImportDirection $direction, SourceDocument $source, ParsedDocument $d): ImportPlan
	{
		$company = $context->company;
		if ($direction !== ImportDirection::Issued) {
			throw new DomainError('import.direction_unsupported', ['direction' => $direction->value]);
		}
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
		if ($number === '' || mb_strlen($number) > 20) {
			throw new DomainError('import.document.number_invalid', ['number' => $number]);
		}
		if ($d->currency !== $company->getDefaultCurrency()) {
			throw new DomainError('import.document.currency', ['currency' => $d->currency, 'company' => $company->getDefaultCurrency()]);
		}
		if (!self::isSupplier($company, $d->supplier)) {
			throw new DomainError('import.document.supplier_mismatch', ['name' => $d->supplier->name, 'ico' => $d->supplier->ico ?? '–']);
		}
		// režim DPH podle registrace firmy k DUZP: registrace se zadává před importem
		$vatDay = $d->taxableSupplyDate ?? $d->issueDate;
		$withVat = $d->vatApplicable || !$d->vatTotal->isZero() || array_filter($d->lines, static fn($l) => !$l->vatAmount->isZero()) !== [];
		if ($withVat !== $company->vatStatusAt($vatDay)->isPayer()) {
			throw new DomainError('import.document.vat_status_mismatch', [
				'date' => $vatDay->format('j. n. Y'),
				'status' => $withVat ? 'neplátce' : 'plátce',
			]);
		}
		if (!$d->deposits->isZero()) {
			throw new DomainError('import.document.deposits_unsupported');
		}
		if (trim($d->customer->name) === '') {
			throw new DomainError('invoice.issue.no_customer');
		}
		if ($d->lines === []) {
			throw new DomainError('invoice.issue.no_items');
		}

		$currency = $d->currency;
		$items = [];
		foreach ($d->lines as $index => $line) {
			$position = $index + 1;
			$name = mb_substr(trim($line->name), 0, 255);
			if ($name === '') {
				throw new DomainError('import.document.line_name', ['line' => $position]);
			}
			if ($line->quantity->strippedOfTrailingZeros()->getScale() > 3 || $line->quantity->abs()->isGreaterThanOrEqualTo(1_000_000_000)) {
				throw new DomainError('import.document.line_quantity', ['line' => $position, 'quantity' => (string) $line->quantity]);
			}
			try {
				$unitPrice = Money::of($line->unitPrice->strippedOfTrailingZeros(), $currency);
				$lineTotal = Money::of($line->lineTotal->strippedOfTrailingZeros(), $currency);
			} catch (MathException) {
				throw new DomainError('import.document.line_precision', ['line' => $position, 'price' => (string) $line->unitPrice]);
			}
			$calculated = $unitPrice->multipliedBy($line->quantity, RoundingMode::HalfUp);
			if (!$calculated->isEqualTo($lineTotal)) {
				throw new DomainError('import.document.line_mismatch', [
					'line' => $position, 'expected' => (string) $lineTotal->getAmount(), 'calculated' => (string) $calculated->getAmount(),
				]);
			}
			$rate = $withVat && $line->vatRate !== null ? $line->vatRate : null;
			if ($rate !== null && !$this->calculator->vatRates()->isValidAt($rate, $vatDay)) {
				throw new DomainError('import.document.vat_rate_invalid', ['line' => $position, 'rate' => (string) $rate->strippedOfTrailingZeros(), 'date' => $vatDay->format('j. n. Y')]);
			}
			$items[] = new ItemData($name, $line->quantity, mb_substr($line->unit, 0, 10), $unitPrice, null, $rate);
		}

		$rounding = $d->rounding->isZero() ? Rounding::None : Rounding::WholeCurrency;
		try {
			$expected = Money::of($d->payable->strippedOfTrailingZeros(), $currency);
		} catch (MathException) {
			throw new DomainError('import.document.total_mismatch', ['expected' => (string) $d->payable, 'calculated' => '?']);
		}
		$total = $this->calculator->calculate($currency, $items, $rounding, $withVat)->total;
		if (!$total->isEqualTo($expected)) {
			throw new DomainError('import.document.total_mismatch', ['expected' => (string) $expected->getAmount(), 'calculated' => (string) $total->getAmount()]);
		}
		if (!$total->isPositive()) {
			throw new DomainError('invoice.issue.total_not_positive');
		}

		$dueDate = $d->payment->dueDate ?? $d->issueDate;
		if ($dueDate < $d->issueDate) {
			throw new DomainError('invoice.issue.due_before_issue');
		}
		$variableSymbol = self::symbol($d->payment->variableSymbol) ?? NumberFormat::variableSymbolOf($number);
		if (!preg_match('~^\d{1,' . NumberFormat::MaxVariableSymbolLength . '}$~D', $variableSymbol)) {
			throw new DomainError('import.document.variable_symbol', ['number' => $number]);
		}

		$contact = $this->contacts->findByIcoOrName($company->getAccountId(), $d->customer->ico, $d->customer->name);
		$newContactKey = $contact === null && $context->createContacts ? ($d->customer->ico ?? mb_strtolower(trim($d->customer->name))) : null;

		return new ImportPlan(
			source: $source,
			document: $d,
			number: $number,
			variableSymbol: $variableSymbol,
			dueDate: $dueDate,
			items: $items,
			rounding: $rounding,
			total: $expected,
			contact: $contact,
			newContact: $newContactKey === null ? null : self::contactData($d->customer),
			newContactKey: $newContactKey,
			numberSeries: self::matchingSeries($context->series, $number, $d->issueDate),
			paymentMethod: self::paymentMethod($context->paymentMethods, $d),
			bankAccount: self::bankAccount($context->bankAccounts, $d),
		);
	}


	/**
	 * @param array<string, Contact> $created nově založené kontakty v dávce (podle IČO / názvu)
	 * @param array<string, StoredFile> $stored uložené původní soubory (soubor s více doklady jen jednou)
	 */
	private function persist(TenantContext $ctx, Company $company, DocumentImport $import, ImportPlan $plan, ?User $user, array &$created, array &$stored): Document
	{
		$d = $plan->document;
		$contact = $plan->contact;
		if ($contact === null && $plan->newContact !== null && $plan->newContactKey !== null) {
			$contact = $created[$plan->newContactKey] ??= $this->createContact($ctx, $company, $plan->newContact);
		}
		$sourceFile = $stored[$plan->source->filename] ??= $this->storeSource($company, $import, $plan->source, count($stored) + 1);

		$customer = self::snapshot($d->customer);
		$document = new Document($company, DocumentType::Invoice, $user, new DraftData(
			contact: $contact,
			customer: $customer,
			issueDate: $d->issueDate,
			dueDate: $plan->dueDate,
			paymentMethod: $plan->paymentMethod,
			bankAccount: $plan->bankAccount,
			numberSeries: $plan->numberSeries,
			variableSymbol: $plan->variableSymbol,
			constantSymbol: self::symbol($d->payment->constantSymbol),
			specificSymbol: self::symbol($d->payment->specificSymbol),
			noteBefore: $d->note,
			noteFooter: '',
			items: $plan->items,
			category: $company->getDefaultIncomeCategory(),
			taxableSupplyDate: $d->taxableSupplyDate,
			vatMode: $d->vatApplicable || array_filter($plan->items, static fn($i) => $i->vatRate !== null) !== [] ? VatMode::WithVat : null,
		), $this->calculator);
		$this->documents->add($document);
		$this->transaction->flush(); // položky se vkládají ke konceptu (trigger neměnnosti)

		$document->issueImported(new ImportedIssue(
			number: $plan->number,
			variableSymbol: $plan->variableSymbol,
			taxableSupplyDate: $d->taxableSupplyDate,
			supplier: self::snapshot($d->supplier),
			supplierVatPayer: $d->vatApplicable,
			supplierPhone: self::cut($d->supplier->phone, 50),
			supplierBank: self::bankSnapshot($d),
			customer: $customer,
			rounding: $plan->rounding,
			expectedTotal: $plan->total,
			import: $import,
			sourceFile: $sourceFile,
		), $user, $this->clock->now(), InvoicePdfService::TemplateVersion, $this->calculator);
		if ($plan->numberSeries !== null) {
			$this->allocator->registerExternal($plan->numberSeries, $d->issueDate, $plan->number);
		}
		// převzatý doklad je odeslaný a zamčený (issueImported) – záznam do historie odeslání
		$this->mail->add(DocumentDelivery::import($document, $this->clock->now(), $plan->source->filename, $user, $ctx->channel));
		$this->transaction->flush();
		$this->audit->record($ctx, 'document.imported', 'document', $document->getId(), [
			'importId' => $import->getId(),
			'format' => $d->format,
			'number' => $plan->number,
			'total' => (string) $document->getTotal()->getAmount(),
			'contentHash' => $document->getContentHash(),
			'source' => $plan->source->filename,
		]);
		return $document;
	}


	/**
	 * @param array<string, Contact> $created
	 * @param array<string, StoredFile> $stored
	 */
	private function persistReceived(TenantContext $ctx, Company $company, DocumentImport $import, ImportPlan $plan, ?User $user, array &$created, array &$stored): Document
	{
		$contact = $plan->contact;
		if ($contact === null && $plan->newContact !== null && $plan->newContactKey !== null) {
			$contact = $created[$plan->newContactKey] ??= $this->createContact($ctx, $company, $plan->newContact);
		}
		$sourceFile = $stored[$plan->source->filename] ??= $this->storeSource($company, $import, $plan->source, count($stored) + 1);
		$document = $this->received->persist($ctx, $plan, $contact, $sourceFile, $user);
		$this->transaction->flush();
		$this->audit->record($ctx, 'document.imported', 'document', $document->getId(), [
			'importId' => $import->getId(),
			'format' => $plan->document->format,
			'number' => $document->getNumber(),
			'supplierNumber' => $plan->number,
			'total' => (string) $document->getTotal()->getAmount(),
			'source' => $plan->source->filename,
		]);
		return $document;
	}


	private function createContact(TenantContext $ctx, Company $company, ContactData $data): Contact
	{
		$contact = new Contact($company->getAccount(), $data);
		$this->contacts->add($contact);
		$this->transaction->flush();
		$this->audit->record($ctx, 'contact.created', 'contact', $contact->getId(), ['name' => $data->name, 'source' => 'import']);
		return $contact;
	}


	private function storeSource(Company $company, DocumentImport $import, SourceDocument $source, int $sequence): StoredFile
	{
		$name = basename($source->filename);
		$safe = (string) preg_replace('~[^A-Za-z0-9._-]+~', '-', $name);
		$file = new StoredFile(
			$company->getAccountId(),
			$company->getId(),
			FileKind::ImportSource,
			sprintf('%d/%d/imports/%d/%04d-%s', $company->getAccountId(), $company->getId(), $import->getId(), $sequence, mb_substr($safe, 0, 150)),
			mb_substr($name, 0, 255),
			str_starts_with($source->content, "PK\x03\x04") ? 'application/zip' : 'application/xml',
			$source->content,
		);
		$this->storage->write($file->getPath(), $source->content);
		$this->files->add($file);
		return $file;
	}


	private function summary(SourceDocument $source, ParsedDocument $d, bool $received = false): ImportedDocumentDto
	{
		$party = $received ? $d->supplier : $d->customer;
		return new ImportedDocumentDto(
			filename: $source->filename,
			status: ImportedDocumentDto::Ready,
			number: $d->number,
			issueDate: Formats::date($d->issueDate),
			dueDate: Formats::date($d->payment->dueDate),
			customerName: $party->name !== '' ? $party->name : null,
			customerIco: $party->ico,
			total: (string) $d->payable,
			currency: $d->currency,
		);
	}


	/** dodavatel ve zdroji = firma */
	private static function isSupplier(Company $company, ParsedParty $supplier): bool
	{
		return self::isCompany($company, $supplier);
	}


	/** @internal strana ve zdroji = firma: podle IČO, chybí-li na jedné straně, podle názvu */
	public static function isCompany(Company $company, ParsedParty $supplier): bool
	{
		$ico = $company->getIco();
		if ($ico !== null && $ico !== '' && $supplier->ico !== null) {
			return ltrim($ico, '0') === ltrim($supplier->ico, '0');
		}
		return mb_strtolower(trim($company->getName())) === mb_strtolower(trim($supplier->name));
	}


	/** @param list<NumberSeries> $series */
	private static function matchingSeries(array $series, string $number, \DateTimeImmutable $issueDate): ?NumberSeries
	{
		usort($series, static fn(NumberSeries $a, NumberSeries $b) => $b->isDefault() <=> $a->isDefault());
		foreach ($series as $s) {
			if ($s->numberFormat()->matchesDate($number, $issueDate)) {
				return $s;
			}
		}
		return null;
	}


	/**
	 * @param list<PaymentMethod> $methods
	 * @internal i pro ReceivedImportService
	 */
	public static function paymentMethod(array $methods, ParsedDocument $d): ?PaymentMethod
	{
		if ($d->payment->means === null) {
			return null;
		}
		$code = PaymentMethodCode::from($d->payment->means->value);
		$matching = array_values(array_filter($methods, static fn(PaymentMethod $m) => $m->getCode() === $code));
		usort($matching, static fn(PaymentMethod $a, PaymentMethod $b) => $b->isDefault() <=> $a->isDefault());
		return $matching[0] ?? null;
	}


	/** @param list<BankAccount> $accounts */
	private static function bankAccount(array $accounts, ParsedDocument $d): ?BankAccount
	{
		$number = $d->payment->accountNumber;
		if ($number === null || !preg_match('~^(?:(\d{1,6})-)?(\d{1,10})$~D', $number, $m)) {
			return null;
		}
		foreach ($accounts as $account) {
			if ($account->hasNumber($m[1], $m[2], $d->payment->bankCode)) {
				return $account;
			}
		}
		return null;
	}


	/** @internal i pro ReceivedImportService */
	public static function snapshot(ParsedParty $p): PartySnapshot
	{
		return new PartySnapshot(
			(string) self::cut($p->name, 255),
			$p->ico,
			$p->dic,
			(string) self::cut($p->street, 255),
			(string) self::cut($p->city, 255),
			(string) self::cut($p->zip, 20),
			preg_match('~^[A-Z]{2}$~D', $p->country) ? $p->country : 'CZ',
			self::cut($p->email, 255),
		);
	}


	/** @internal i pro ReceivedImportService */
	public static function contactData(ParsedParty $p): ContactData
	{
		$s = self::snapshot($p);
		return new ContactData($s->name, $s->ico, $s->dic, new Address($s->street, $s->city, $s->zip, $s->country), $s->email, self::cut($p->phone, 50), null);
	}


	/** @internal i pro ReceivedImportService */
	public static function bankSnapshot(ParsedDocument $d): BankSnapshot
	{
		$p = $d->payment;
		return new BankSnapshot(
			$p->accountNumber !== null && strlen($p->accountNumber) <= 20 ? $p->accountNumber : null,
			$p->bankCode !== null && preg_match('~^\d{4}$~D', $p->bankCode) ? $p->bankCode : null,
			$p->iban !== null && strlen($p->iban) <= 34 ? $p->iban : null,
			$p->bic !== null && strlen($p->bic) <= 11 ? $p->bic : null,
		);
	}


	/**
	 * platební symbol: jen číslice, nejvýše 10; jinak null
	 * @internal i pro ReceivedImportService
	 */
	public static function symbol(?string $value): ?string
	{
		$value = $value === null ? '' : trim($value);
		return preg_match('~^\d{1,10}$~D', $value) ? $value : null;
	}


	private static function cut(?string $value, int $length): ?string
	{
		return $value === null ? null : mb_substr(trim($value), 0, $length);
	}


	/** @param list<SourceFile> $files */
	private static function filenames(array $files): string
	{
		$names = array_map(static fn(SourceFile $f) => $f->filename, $files);
		$text = implode(', ', array_slice($names, 0, 5));
		return count($names) > 5 ? $text . ' … (' . count($names) . ')' : $text;
	}
}
