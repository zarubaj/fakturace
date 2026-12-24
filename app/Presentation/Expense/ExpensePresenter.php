<?php

declare(strict_types=1);

namespace App\Presentation\Expense;

use App\Application\Company\ListPaymentMethodsQuery;
use App\Application\Company\ListUnitsQuery;
use App\Application\Contact\ListContactsQuery;
use App\Application\Currency\Currencies;
use App\Application\Expense\CancelReceivedDocumentHandler;
use App\Application\Expense\CreateReceivedFromTransactionHandler;
use App\Application\Expense\DeleteReceivedDocumentHandler;
use App\Application\Expense\DocumentAttachmentsHandler;
use App\Application\Expense\GetReceivedDocumentQuery;
use App\Application\Expense\ListReceivedDocumentsQuery;
use App\Application\Expense\ReceivedDocumentDto;
use App\Application\Expense\ReceivedInputs;
use App\Application\Expense\RecordReceivedDocumentHandler;
use App\Application\Expense\RecordReceivedPaymentHandler;
use App\Application\Expense\SaveReceivedDocumentHandler;
use App\Application\Finance\ListCategoriesQuery;
use App\Application\Pdf\QrPaymentImage;
use App\Application\Upload\UploadFormats;
use App\Application\Vat\ListVatRatesQuery;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;
use App\Presentation\Invoice\InvoicePresenter;
use App\Presentation\UI\CategoryOptions;
use App\Presentation\UI\SecuredPresenter;
use App\Presentation\UI\UploadField;
use Contributte\FormMultiplier\Multiplier;
use Nette\Application\Attributes\Persistent;
use Nette\Application\Responses\CallbackResponse;
use Nette\Application\UI\Form;
use Nette\Http\FileUpload;
use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Nette\Forms\Container;


/** Přijaté doklady (faktury a účtenky od dodavatelů): seznam, editor s DPH, detail s úhradami. */
final class ExpensePresenter extends SecuredPresenter
{
	/** draft | issued | unpaid | paid | overdue | cancelled */
	#[Persistent]
	public ?string $status = null;

	#[Persistent]
	public ?string $year = null;

	#[Persistent]
	public ?string $q = null;

	/** invoice | receipt */
	#[Persistent]
	public ?string $type = null;

	#[Persistent]
	public int $page = 1;

	private ?ReceivedDocumentDto $document = null;

	/** typ nového dokladu (invoice | receipt) */
	private string $newType = 'invoice';

	/** nový doklad z odchozího bankovního pohybu (po uložení se s ním spáruje) */
	private ?int $transactionId = null;

	/** @var array<string, mixed> předvyplnění z pohybu */
	private array $transactionDefaults = [];


	public function __construct(
		private readonly ListReceivedDocumentsQuery $list,
		private readonly GetReceivedDocumentQuery $get,
		private readonly SaveReceivedDocumentHandler $save,
		private readonly RecordReceivedDocumentHandler $record,
		private readonly CancelReceivedDocumentHandler $cancel,
		private readonly DeleteReceivedDocumentHandler $delete,
		private readonly RecordReceivedPaymentHandler $payments,
		private readonly DocumentAttachmentsHandler $attachments,
		private readonly CreateReceivedFromTransactionHandler $fromTransaction,
		private readonly ListContactsQuery $contacts,
		private readonly ListPaymentMethodsQuery $paymentMethods,
		private readonly ListUnitsQuery $units,
		private readonly ListCategoriesQuery $categories,
		private readonly Clock $clock,
		private readonly QrPaymentImage $qr,
		private readonly ListVatRatesQuery $vatRates,
		private readonly UploadFormats $uploadFormats,
		private readonly \App\Application\Expense\CheckReceivedSupplierQuery $supplierCheck,
		private readonly \App\Application\Vat\GetVatStatusQuery $vatStatus,
	) {
		parent::__construct();
	}


	// ---------------------------------------------------------------- seznam

	public function renderDefault(): void
	{
		$year = $this->year !== null && ctype_digit($this->year) ? (int) $this->year : null;
		$filter = ['page' => max(1, $this->page), 'limit' => 25, 'year' => $year, 'query' => $this->q ?: null,
			'type' => in_array($this->type, ['invoice', 'receipt'], true) ? $this->type : null];
		match ($this->status) {
			'draft', 'issued', 'cancelled' => $filter['status'] = $this->status,
			'unpaid', 'paid' => $filter['paymentStatus'] = $this->status,
			'overdue' => $filter['overdue'] = true,
			default => null,
		};
		$this->template->result = $this->list->handle($this->tenant(), $filter);
		$this->template->drafts = $this->list->handle($this->tenant(), ['status' => 'draft', 'limit' => 1])->total;
		$this->redrawControl('list');
	}


	protected function createComponentFilterForm(): Form
	{
		$form = $this->createForm(protect: false);
		$form->setMethod('GET');
		$statuses = [
			'draft' => 'ui.expense.status.draft',
			'issued' => 'ui.expense.status.issued',
			'unpaid' => 'ui.invoice.payment_status.unpaid',
			'paid' => 'ui.invoice.payment_status.paid',
			'overdue' => 'ui.invoice.overdue',
			'cancelled' => 'ui.invoice.status.cancelled',
		];
		$form->addSelect('status', 'ui.invoice.filter.status', $statuses)->setPrompt('ui.invoice.filter.all');
		$form->addSelect('type', 'ui.expense.type', ['invoice' => 'ui.expense.types.invoice', 'receipt' => 'ui.expense.types.receipt'])
			->setPrompt('ui.invoice.filter.all');
		$currentYear = (int) $this->clock->today()->format('Y');
		$years = array_combine(range($currentYear, $currentYear - 5), range($currentYear, $currentYear - 5));
		$form->addSelect('year', 'ui.invoice.filter.year', $years)->setTranslator(null)
			->setPrompt($this->translator->translate('ui.invoice.filter.all_years'));
		$form->addText('q', 'ui.invoice.filter.query')
			->setHtmlAttribute('placeholder', $this->translator->translate('ui.expense.filter.query_placeholder'))
			->setHtmlAttribute('data-shortcut', 'search');
		$form->setDefaults([
			'status' => isset($statuses[(string) $this->status]) ? $this->status : null,
			'type' => in_array($this->type, ['invoice', 'receipt'], true) ? $this->type : null,
			'year' => $this->year !== null && isset($years[(int) $this->year]) ? (int) $this->year : null,
			'q' => $this->q,
		]);
		$form->addSubmit('filter', 'ui.invoice.filter.submit');
		$form->onSuccess[] = function (Form $form, array $values): void {
			$this->status = $values['status'] ?: null;
			$this->type = $values['type'] ?: null;
			$this->year = $values['year'] ? (string) $values['year'] : null;
			$this->q = trim((string) $values['q']) ?: null;
			$this->page = 1;
			$this->isAjax() ? $this->redrawControl('list') : $this->redirect('this');
		};
		return $form;
	}


	// ---------------------------------------------------------------- editor

	public function actionEdit(?int $id = null, ?string $type = null, ?int $fromTransaction = null): void
	{
		if ($id === null && $fromTransaction !== null) {
			try {
				$this->transactionDefaults = $this->fromTransaction->defaults($this->tenant(), $fromTransaction);
			} catch (DomainError $e) {
				$this->failWith($e, ':Bank:detail', ['id' => $fromTransaction]);
			}
			$this->transactionId = $fromTransaction;
			$type ??= is_string($this->transactionDefaults['type'] ?? null) ? $this->transactionDefaults['type'] : null;
		}
		$this->template->transactionId = $this->transactionId;
		if ($id !== null) {
			$this->document = $this->load($id);
			if ($this->document->status === 'cancelled') {
				$this->flash('errors.document.not_editable', 'warning');
				$this->redirect('detail', $id);
			}
			$this->newType = $this->document->type;
		} else {
			$this->newType = $type === 'receipt' ? 'receipt' : 'invoice';
		}
		$this->template->document = $this->document;
		$this->template->docType = $this->newType;
	}


	public function renderEdit(): void
	{
		$this->template->vatStatusToday = $this->vatStatus->handle($this->tenant())->status;
		$form = $this->getComponent('documentForm');
		$submitter = $form->isSubmitted();
		if ($this->isAjax() && $submitter !== false && $submitter !== $form['save'] && (!isset($form['saveRecord']) || $submitter !== $form['saveRecord'])) {
			$this->redrawControl('items');
		}
	}


	protected function createComponentDocumentForm(): Form
	{
		$tenant = $this->tenant();
		$receipt = $this->newType === 'receipt';
		$form = $this->createForm();

		$contacts = [];
		foreach ($this->contacts->allActive($tenant) as $contact) {
			$contacts[$contact->id] = $contact->name . ($contact->ico !== null ? " ({$contact->ico})" : '');
		}
		$form->addSelect('contactId', 'ui.expense.form.contact', $contacts)->setTranslator(null)
			->setPrompt($this->translator->translate('ui.expense.form.contact_inline'))->checkDefaultValue(false);
		$supplier = $form->addContainer('supplier');
		$supplier->addText('name', 'ui.contact.name')->setMaxLength(255);
		$supplier->addText('ico', 'ui.contact.ico')->setMaxLength(8);
		$supplier->addText('dic', 'ui.contact.dic')->setMaxLength(14);
		$supplier->addText('street', 'ui.contact.street')->setMaxLength(255);
		$supplier->addText('city', 'ui.contact.city')->setMaxLength(255);
		$supplier->addText('zip', 'ui.contact.zip')->setMaxLength(20);

		$number = $form->addText('supplierNumber', 'ui.expense.supplier_number')->setMaxLength(50);
		if (!$receipt) {
			$number->setOption('description', 'ui.expense.form.supplier_number_hint');
		}
		$form->addDate('issueDate', $receipt ? 'ui.expense.purchase_date' : 'ui.expense.issue_date')->setRequired('validation.required');
		$form->addDate('taxableSupplyDate', 'ui.expense.taxable_supply_date')->setOption('description', 'ui.expense.form.taxable_supply_date_hint');
		$form->addDate('receivedAt', 'ui.expense.received_at');
		if (!$receipt) {
			$form->addDate('dueDate', 'ui.invoice.due_date');
		}
		$methods = [];
		$cash = null;
		foreach ($this->paymentMethods->handle($tenant, onlyActive: true) as $method) {
			$methods[$method->id] = $method->label;
			$cash ??= $method->code === 'cash' ? $method->id : null;
		}
		$form->addSelect('paymentMethodId', 'ui.invoice.form.payment_method', $methods)->setTranslator(null);
		$form->addSelect('currency', 'ui.invoice.form.currency', array_combine(Currencies::Supported, Currencies::Supported))
			->setTranslator(null)->setDefaultValue('CZK')->setHtmlAttribute('data-currency');
		$form->addText('exchangeRate', 'ui.invoice.form.exchange_rate')->setHtmlAttribute('inputmode', 'decimal')
			->addCondition(Form::Filled)->addRule(Form::Pattern, 'validation.decimal', '\s*\d+([.,]\d{1,6})?\s*');

		$bank = $form->addContainer('supplierBankAccount');
		$bank->addText('accountNumber', 'ui.bank_account.account_number')->setMaxLength(20);
		$bank->addText('bankCode', 'ui.bank_account.bank_code')->setMaxLength(4);
		$bank->addText('iban', 'ui.bank_account.iban')->setMaxLength(34);
		foreach (['variableSymbol', 'constantSymbol', 'specificSymbol'] as $symbol) {
			$form->addText($symbol, 'ui.invoice.' . (string) preg_replace_callback('~[A-Z]~', static fn($m) => '_' . strtolower($m[0]), $symbol))->setMaxLength(10)
				->addCondition(Form::Filled)->addRule(Form::Pattern, 'validation.digits', '\d{1,10}');
		}

		$categories = CategoryOptions::build($this->categories->handle($tenant, ['direction' => 'expense']),
			$this->document !== null ? [$this->document->categoryId, ...array_map(static fn($i) => $i->categoryId, $this->document->items)] : []);
		$form->addSelect('categoryId', 'ui.invoice.form.category', $categories)->setTranslator(null)
			->setPrompt($this->translator->translate('ui.category.none'))->checkDefaultValue(false);
		$form->addSelect('taxDeductible', 'ui.expense.tax_deductible', [
			'' => 'ui.expense.tax_deductible_by_category',
			'1' => 'ui.expense.tax_deductible_yes',
			'0' => 'ui.expense.tax_deductible_no',
		]);
		$form->addCheckbox('pricesIncludeVat', 'ui.expense.prices_include_vat')->setHtmlAttribute('data-prices-include-vat');
		$form->addText('declaredTotal', 'ui.expense.declared_total')->setHtmlAttribute('inputmode', 'decimal')
			->setOption('description', 'ui.expense.form.declared_total_hint')
			->addCondition(Form::Filled)->addRule(Form::Pattern, 'validation.decimal', '\s*[\d\s]+([.,]\d{1,2})?\s*');
		$form->addCheckbox('vatDeductible', 'ui.expense.vat_deductible')->setDefaultValue(true);
		$form->addInteger('vatDeductionRatio', 'ui.expense.vat_deduction_ratio')->setDefaultValue(100)
			->addRule(Form::Range, 'validation.range', [0, 100]);
		$form->addCheckbox('reverseCharge', 'ui.expense.reverse_charge');
		$form->addTextArea('note', 'ui.invoice.internal_note', null, 2);
		UploadField::configure($form->addMultiUpload('files', 'ui.expense.attachments'), $this->uploadFormats->attachments(), $this->translator,
			'ui.expense.form.files_hint', 'ui.expense.form.files_converted');

		$units = [];
		foreach ($this->units->handle($tenant, onlyActive: true) as $unit) {
			$units[$unit->code] = $unit->label;
		}
		$vatRates = $this->vatRates->options($this->clock->today(), (string) $this->translator->translate('ui.expense.vat_none'), (string) $this->translator->translate('ui.vat.rate_until'));
		$items = new Multiplier(function (Container $item) use ($units, $categories, $vatRates): void {
			$item->addText('name', 'ui.invoice.item.name')->setRequired('validation.required')->setMaxLength(255);
			$item->addText('quantity', 'ui.invoice.item.quantity')->setDefaultValue('1')->setRequired('validation.required')
				->setHtmlAttribute('data-item', 'quantity')->setHtmlAttribute('inputmode', 'decimal')
				->addRule(Form::Pattern, 'validation.decimal', '\s*\d+([.,]\d{1,3})?\s*');
			$item->addSelect('unit', 'ui.invoice.item.unit', $units)->setTranslator(null)->checkDefaultValue(false);
			$item->addText('unitPrice', 'ui.invoice.item.unit_price')->setRequired('validation.required')
				->setHtmlAttribute('data-item', 'unitPrice')->setHtmlAttribute('inputmode', 'decimal')
				->addRule(Form::Pattern, 'validation.decimal', '\s*-?[\d\s]+([.,]\d{1,2})?\s*');
			$item->addSelect('vatRate', 'ui.expense.vat_rate', $vatRates)->setTranslator(null)->setDefaultValue('21')
				->setHtmlAttribute('data-item', 'vatRate');
			$item->addSelect('categoryId', 'ui.invoice.item.category', $categories)->setTranslator(null)
				->setPrompt($this->translator->translate('ui.invoice.item.category_header'))->checkDefaultValue(false);
		}, 1, ReceivedInputs::MaxItems);
		$form['items'] = $items;
		$items->addCreateButton('ui.invoice.item.add')->addClass('btn btn-sm')->setNoValidate();
		$items->addRemoveButton('ui.invoice.item.remove')->addClass('btn btn-ghost btn-sm text-rose-600')
			->addOnCreateCallback(static fn(\Nette\Forms\Controls\SubmitButton $button) => $button->setValidationScope([]));

		$recorded = $this->document !== null && !$this->document->isDraft();
		$form->addSubmit('save', $recorded ? 'ui.common.save' : 'ui.expense.form.save_draft');
		if (!$recorded) {
			$form->addSubmit('saveRecord', 'ui.expense.form.save_and_record');
		}

		$today = $this->clock->today()->format('Y-m-d');
		$form->setDefaults($this->document !== null ? $this->formDefaults($this->document) : $this->transactionFormDefaults() + [
			'issueDate' => $today,
			'receivedAt' => $today,
			// účtenka: výchozí hotově (uhradí se rovnou při zaevidování)
			'paymentMethodId' => $receipt && $cash !== null ? $cash : array_key_first($methods),
		]);

		// chyby při AJAX odeslání: překreslit celý formulář (jinak by se nezobrazily)
		$form->onError[] = function (): void {
			$this->isAjax() ? $this->redrawControl('formArea') : null;
		};
		$form->onSuccess[] = function (Form $form, array $values): void {
			$input = $this->toInput($values);
			$record = isset($form['saveRecord']) && $form->isSubmitted() === $form['saveRecord'];
			try {
				$document = $this->transactionId !== null
					? $this->fromTransaction->handle($this->tenant(), $this->transactionId, $input + ['attachments' => $this->uploads($values['files'] ?? [])])
					: $this->save->handle($this->tenant(), $this->document?->id, $input + ['attachments' => $this->uploads($values['files'] ?? [])], $record);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				$this->isAjax() ? $this->redrawControl('formArea') : null;
				return;
			} catch (DomainError $e) {
				$form->addError($this->errors->domain($e), false);
				$this->isAjax() ? $this->redrawControl('formArea') : null;
				return;
			}
			$this->flash($document->isDraft() ? 'ui.expense.flash.draft_saved' : 'ui.expense.flash.saved');
			$this->redirect('detail', $document->id);
		};
		return $form;
	}


	/** @return array<string, mixed> předvyplnění formuláře z pohybu (vstup služby → hodnoty formuláře) */
	private function transactionFormDefaults(): array
	{
		$d = $this->transactionDefaults;
		if ($d === []) {
			return [];
		}
		$comma = static fn(mixed $v): string => str_replace('.', ',', is_scalar($v) ? (string) $v : '');
		$items = [];
		foreach (is_array($d['items'] ?? null) ? $d['items'] : [] as $item) {
			$items[] = ['name' => $item['name'] ?? '', 'quantity' => '1', 'unitPrice' => $comma($item['unitPrice'] ?? ''), 'vatRate' => $item['vatRate'] ?? 'none'];
		}
		return array_filter([
			'contactId' => $d['contactId'] ?? null,
			'supplier' => $d['supplier'] ?? null,
			'issueDate' => $d['issueDate'] ?? null,
			'taxableSupplyDate' => $d['taxableSupplyDate'] ?? null,
			'receivedAt' => $d['receivedAt'] ?? null,
			'dueDate' => $d['dueDate'] ?? null,
			'paymentMethodId' => $d['paymentMethodId'] ?? null,
			'supplierBankAccount' => $d['supplierBankAccount'] ?? null,
			'variableSymbol' => $d['variableSymbol'] ?? null,
			'currency' => $d['currency'] ?? null,
			'items' => $items,
		], static fn($v) => $v !== null && $v !== []);
	}


	/** @return array<string, mixed> */
	private function formDefaults(ReceivedDocumentDto $d): array
	{
		$comma = static fn(?string $v): ?string => $v === null ? null : str_replace('.', ',', $v);
		$items = [];
		foreach ($d->items as $item) {
			$items[] = [
				'name' => $item->name,
				'quantity' => $comma($item->quantity),
				'unit' => $item->unit,
				// ceny s DPH: jednotková cena je zadaná včetně daně, uložená tak, jak byla zadaná
				'unitPrice' => $comma($item->unitPrice),
				'vatRate' => $item->vatRate === null ? 'none' : (string) (int) (float) $item->vatRate,
				'categoryId' => $item->categoryId,
			];
		}
		return [
			'contactId' => $d->contactId,
			'supplier' => $d->contactId === null ? $d->supplier->toArray() : [],
			'supplierNumber' => $d->supplierNumber,
			'issueDate' => $d->issueDate,
			'taxableSupplyDate' => $d->taxableSupplyDate,
			'receivedAt' => $d->receivedAt,
			'dueDate' => $d->dueDate,
			'paymentMethodId' => $d->paymentMethodId,
			'currency' => $d->currency,
			'exchangeRate' => $d->currency === 'CZK' ? null : $comma(rtrim(rtrim($d->exchangeRate, '0'), '.')),
			'supplierBankAccount' => ['accountNumber' => $d->supplierBank->accountNumber, 'bankCode' => $d->supplierBank->bankCode, 'iban' => $d->supplierBank->iban],
			'variableSymbol' => $d->variableSymbol,
			'constantSymbol' => $d->constantSymbol,
			'specificSymbol' => $d->specificSymbol,
			'categoryId' => $d->categoryId,
			'taxDeductible' => $d->taxDeductible === null ? '' : ($d->taxDeductible ? '1' : '0'),
			'pricesIncludeVat' => $d->pricesIncludeVat,
			'declaredTotal' => $comma($d->declaredTotal),
			'vatDeductible' => $d->vatDeductible,
			'vatDeductionRatio' => $d->vatDeductionRatio,
			'reverseCharge' => $d->reverseCharge,
			'note' => $d->internalNote,
			'items' => $items ?: [['quantity' => '1']],
		];
	}


	/**
	 * @param array<string, mixed> $values
	 * @return array<string, mixed>
	 */
	private function toInput(array $values): array
	{
		$date = static fn(mixed $d): ?string => $d instanceof \DateTimeInterface ? $d->format('Y-m-d') : null;
		$decimal = static fn(mixed $v): ?string => trim((string) $v) === '' ? null : InvoicePresenter::decimal((string) $v);
		$items = [];
		foreach ((array) $values['items'] as $item) {
			$items[] = [
				'name' => $item['name'],
				'quantity' => $decimal($item['quantity']),
				'unit' => $item['unit'],
				'unitPrice' => $decimal($item['unitPrice']),
				'vatRate' => (string) $item['vatRate'], // klíče selectu „21“ apod. PHP převede na int
				'categoryId' => $item['categoryId'] ?? null,
			];
		}
		$currency = (string) ($values['currency'] ?? 'CZK');
		/** @var array<string, mixed> $bank */
		$bank = (array) $values['supplierBankAccount'];
		return [
			'type' => $this->newType,
			'contactId' => $values['contactId'],
			'supplier' => $values['contactId'] === null ? (array) $values['supplier'] : null,
			'supplierNumber' => $values['supplierNumber'],
			'issueDate' => $date($values['issueDate']),
			'taxableSupplyDate' => $date($values['taxableSupplyDate']),
			'receivedAt' => $date($values['receivedAt']),
			'dueDate' => $date($values['dueDate'] ?? null),
			'paymentMethodId' => $values['paymentMethodId'],
			'currency' => $currency,
			'exchangeRate' => $currency !== 'CZK' ? $decimal($values['exchangeRate']) : null,
			'supplierBankAccount' => array_map(static fn($v) => is_string($v) ? strtoupper(str_replace(' ', '', $v)) : $v, $bank),
			'variableSymbol' => $values['variableSymbol'],
			'constantSymbol' => $values['constantSymbol'],
			'specificSymbol' => $values['specificSymbol'],
			'categoryId' => $values['categoryId'] ?? null,
			'taxDeductible' => $values['taxDeductible'] === '' ? null : $values['taxDeductible'] === '1',
			'pricesIncludeVat' => (bool) $values['pricesIncludeVat'],
			'declaredTotal' => $decimal($values['declaredTotal']),
			'vatDeductible' => (bool) $values['vatDeductible'],
			'vatDeductionRatio' => (int) $values['vatDeductionRatio'],
			'reverseCharge' => (bool) $values['reverseCharge'],
			'note' => $values['note'],
			'items' => $items,
		];
	}


	/**
	 * nahrané soubory → vstup služby (base64, jako z API)
	 * @param mixed $files
	 * @return list<array{filename: string, content: string}>
	 */
	private function uploads(mixed $files): array
	{
		$result = [];
		foreach (is_array($files) ? $files : [] as $file) {
			if ($file instanceof FileUpload && $file->isOk()) {
				$result[] = ['filename' => $file->getUntrustedName(), 'content' => base64_encode($file->getContents() ?? '')];
			}
		}
		return $result;
	}


	// ---------------------------------------------------------------- detail

	public function actionDetail(int $id): void
	{
		$this->document = $this->load($id);
	}


	public function renderDetail(int $id): void
	{
		$this->template->document = $this->document;
		$this->template->audit = $this->get->audit($this->tenant(), $id);
		$this->template->qrSvg = $this->document?->spayd !== null ? $this->qr->svg($this->document->spayd, 180) : null;
		$this->template->supplierCheck = $this->document !== null && $this->document->status !== 'cancelled' ? $this->supplierCheck->handle($this->tenant(), $id) : null;
		$this->template->vatStatus = $this->document !== null
			? $this->vatStatus->handle($this->tenant(), ['date' => $this->document->taxableSupplyDate ?? $this->document->issueDate])->status : 'none';
	}


	public function handleRecord(): void
	{
		try {
			$this->record->handle($this->tenant(), $this->documentId());
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash('ui.expense.flash.recorded');
		$this->redirect('this');
	}


	public function handleDelete(): void
	{
		try {
			$this->delete->handle($this->tenant(), $this->documentId());
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash('ui.expense.flash.deleted');
		$this->redirect('default');
	}


	/** příloha: náhled (inline) nebo stažení */
	public function actionAttachment(int $id, int $attachmentId, bool $download = false): void
	{
		try {
			$file = $this->attachments->download($this->tenant(), $id, $attachmentId);
		} catch (DomainError $e) {
			$this->failWith($e, 'detail', ['id' => $id]);
		}
		$this->sendResponse(new CallbackResponse(static function (IRequest $request, IResponse $response) use ($file, $download): void {
			$response->setContentType($file->mimeType);
			$response->setHeader('Content-Disposition', ($download ? 'attachment' : 'inline') . '; filename="' . addcslashes($file->filename, '"\\') . '"');
			$response->setHeader('Content-Length', (string) strlen($file->content));
			$response->setHeader('Cache-Control', 'private, no-store');
			$response->setHeader('X-Content-Type-Options', 'nosniff');
			echo $file->content;
		}));
	}


	public function handleRemoveAttachment(int $attachmentId): void
	{
		try {
			$this->attachments->remove($this->tenant(), $this->documentId(), $attachmentId);
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash('ui.expense.flash.attachment_removed');
		$this->redirect('this');
	}


	public function handlePrimaryAttachment(int $attachmentId): void
	{
		try {
			$this->attachments->setPrimary($this->tenant(), $this->documentId(), $attachmentId);
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->redirect('this');
	}


	protected function createComponentAttachmentForm(): Form
	{
		$form = $this->createForm();
		UploadField::configure($form->addMultiUpload('files', 'ui.expense.add_attachment')->setRequired('validation.required'),
			$this->uploadFormats->attachments(), $this->translator);
		$form->addSubmit('send', 'ui.expense.upload');
		$form->onSuccess[] = function (Form $form, array $values): void {
			try {
				foreach ($this->uploads($values['files']) as $file) {
					$this->attachments->addContent($this->tenant(), $this->documentId(), $file['filename'], (string) base64_decode($file['content'], true));
				}
			} catch (DomainError $e) {
				$this->failWith($e);
			}
			$this->flash('ui.expense.flash.attachment_added');
			$this->redirect('this');
		};
		return $form;
	}


	public function handleDeletePayment(int $paymentId): void
	{
		try {
			$this->payments->delete($this->tenant(), $this->documentId(), $paymentId);
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash('ui.payment.flash.deleted');
		$this->redirect('this');
	}


	protected function createComponentCancelForm(): Form
	{
		$form = $this->createForm();
		$form->addText('reason', 'ui.invoice.cancel.reason')->setRequired('validation.required')->setMaxLength(255);
		$form->addSubmit('send', 'ui.expense.cancel')->setOption('danger', true);
		$form->onSuccess[] = function (Form $form, array $values): void {
			try {
				$this->cancel->handle($this->tenant(), $this->documentId(), (string) $values['reason']);
			} catch (DomainError $e) {
				$this->failWith($e);
			}
			$this->flash('ui.expense.flash.cancelled');
			$this->redirect('this');
		};
		return $form;
	}


	protected function createComponentPaymentForm(): Form
	{
		$form = $this->createForm();
		$form->addDate('paidOn', 'ui.payment.paid_on')->setRequired('validation.required')->setDefaultValue($this->clock->today()->format('Y-m-d'));
		$form->addText('amount', 'ui.payment.amount')->setRequired('validation.required')->setHtmlAttribute('inputmode', 'decimal')
			->addRule(Form::Pattern, 'validation.decimal', '\s*[\d\s]+([.,]\d{1,2})?\s*');
		if ($this->document !== null && $this->document->currency !== 'CZK') {
			$form->addText('nativeAmount', 'ui.expense.native_amount')->setHtmlAttribute('inputmode', 'decimal')
				->setOption('description', 'ui.expense.native_amount_hint')
				->addCondition(Form::Filled)->addRule(Form::Pattern, 'validation.decimal', '\s*[\d\s]+([.,]\d{1,2})?\s*');
		}
		$form->addText('note', 'ui.payment.note')->setMaxLength(255);
		$form->addSubmit('send', 'ui.payment.record');
		if ($this->document !== null) {
			$form->setDefaults(['amount' => str_replace('.', ',', $this->document->remainingAmount)]);
		}
		$form->onSuccess[] = function (Form $form, array $values): void {
			try {
				$this->payments->handle($this->tenant(), $this->documentId(), [
					'paidOn' => $values['paidOn'] instanceof \DateTimeInterface ? $values['paidOn']->format('Y-m-d') : null,
					'amount' => InvoicePresenter::decimal((string) $values['amount']),
					'nativeAmount' => trim((string) ($values['nativeAmount'] ?? '')) !== '' ? InvoicePresenter::decimal((string) $values['nativeAmount']) : null,
					'paymentMethodId' => $this->document?->paymentMethodId,
					'note' => $values['note'],
				]);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				return;
			} catch (DomainError $e) {
				$form->addError($this->errors->domain($e), false);
				return;
			}
			$this->flash('ui.payment.flash.recorded');
			$this->redirect('this');
		};
		return $form;
	}


	// ---------------------------------------------------------------- pomocné

	private function load(int $id): ReceivedDocumentDto
	{
		try {
			return $this->document = $this->get->handle($this->tenant(), $id);
		} catch (DomainError $e) {
			$this->failWith($e, 'default');
		}
	}


	private function documentId(): int
	{
		return $this->document->id ?? (int) $this->getParameter('id');
	}
}
