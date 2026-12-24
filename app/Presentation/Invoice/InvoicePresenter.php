<?php

declare(strict_types=1);

namespace App\Presentation\Invoice;

use App\Application\Company\ListBankAccountsQuery;
use App\Application\Company\ListPaymentMethodsQuery;
use App\Application\Company\ListUnitsQuery;
use App\Application\Contact\ListContactsQuery;
use App\Application\Contact\SaveContactHandler;
use App\Application\Invoice\CancelInvoiceHandler;
use App\Application\Invoice\CreateInvoiceDraftHandler;
use App\Application\Invoice\DeleteInvoiceHandler;
use App\Application\Invoice\DeletePaymentHandler;
use App\Application\Invoice\GetInvoiceQuery;
use App\Application\Invoice\InvoiceDto;
use App\Application\Invoice\InvoiceInputs;
use App\Application\Invoice\IssueInvoiceHandler;
use App\Application\Invoice\IssuedDocumentKind;
use App\Application\Invoice\IssueInvoiceFromProformaHandler;
use App\Application\Invoice\ListInvoicesQuery;
use App\Application\Invoice\OffsetCorrectionHandler;
use App\Application\Invoice\PreviewInvoiceTotalsQuery;
use App\Application\Invoice\RecordPaymentHandler;
use App\Application\Invoice\UpdateInternalNoteHandler;
use App\Application\Invoice\UpdateInvoiceHandler;
use App\Application\Invoice\UnlockInvoiceHandler;
use App\Application\Invoice\MarkInvoiceSentHandler;
use App\Application\Invoice\RefreshInvoiceSupplierHandler;
use App\Application\Mail\EmailDraftDto;
use App\Application\Mail\ListDocumentDeliveriesQuery;
use App\Application\Mail\PrepareInvoiceEmailQuery;
use App\Application\Mail\SendInvoiceEmailHandler;
use App\Application\Invoice\UpdateTagsHandler;
use App\Application\Invoice\UpdateCategoriesHandler;
use App\Application\Finance\ListCategoriesQuery;
use App\Application\Company\GetCompanySettingsQuery;
use App\Application\NumberSeries\ListNumberSeriesQuery;
use App\Application\NumberSeries\PreviewNextNumberQuery;
use App\Application\Invoice\GetInvoiceSourceQuery;
use App\Application\Pdf\GetInvoicePdfQuery;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\DomainError;
use App\Application\Currency\Currencies;
use App\Presentation\Format\MoneyFormatter;
use App\Presentation\UI\CategoryOptions;
use App\Presentation\UI\FormFactory;
use App\Presentation\UI\SecuredPresenter;
use Contributte\FormMultiplier\Multiplier;
use Nette\Application\Attributes\Persistent;
use Nette\Application\Responses\CallbackResponse;
use Nette\Application\UI\Form;
use Nette\Forms\Container;
use Nette\Http\IRequest;
use Nette\Http\IResponse;


/**
 * Faktury a výzvy k úhradě (parametr kind z routy: faktury/… = invoice, vyzvy/… = proforma): seznam s filtrem, editor
 * (koncept i vystavený nezamčený doklad), detail (vystavení, platby, storno, odeslání e-mailem, zámek), PDF.
 */
final class InvoicePresenter extends SecuredPresenter
{
	#[Persistent]
	public ?string $status = null;

	/** rok jako řetězec: GET filtr posílá prázdnou hodnotu, kterou by typ int odmítl (404) */
	#[Persistent]
	public ?string $year = null;

	#[Persistent]
	public ?string $q = null;

	/** yes | no */
	#[Persistent]
	public ?string $sent = null;

	/** režim DPH (VatMode) – filtr jen u firmy s registrací k DPH */
	#[Persistent]
	public ?string $vat = null;

	#[Persistent]
	public int $page = 1;

	/** invoice | proforma (výzva k úhradě) – pevný parametr rout faktury/… a vyzvy/… */
	#[Persistent]
	public string $kind = 'invoice';

	private ?InvoiceDto $invoice = null;

	private ?EmailDraftDto $emailDraft = null;


	public function __construct(
		private readonly ListCategoriesQuery $categories,
		private readonly UpdateCategoriesHandler $updateCategories,
		private readonly GetCompanySettingsQuery $companySettings,
		private readonly ListInvoicesQuery $listInvoices,
		private readonly GetInvoiceQuery $getInvoice,
		private readonly CreateInvoiceDraftHandler $createDraft,
		private readonly UpdateInvoiceHandler $updateInvoice,
		private readonly UnlockInvoiceHandler $unlock,
		private readonly MarkInvoiceSentHandler $markSent,
		private readonly RefreshInvoiceSupplierHandler $refreshSupplier,
		private readonly PrepareInvoiceEmailQuery $prepareEmail,
		private readonly SendInvoiceEmailHandler $sendEmail,
		private readonly ListDocumentDeliveriesQuery $deliveries,
		private readonly DeleteInvoiceHandler $deleteInvoice,
		private readonly IssueInvoiceHandler $issue,
		private readonly CancelInvoiceHandler $cancel,
		private readonly RecordPaymentHandler $recordPayment,
		private readonly OffsetCorrectionHandler $offsetCorrection,
		private readonly PreviewInvoiceTotalsQuery $previewTotals,
		private readonly MoneyFormatter $money,
		private readonly IssueInvoiceFromProformaHandler $invoiceFromProforma,
		private readonly DeletePaymentHandler $deletePayment,
		private readonly UpdateInternalNoteHandler $updateNote,
		private readonly UpdateTagsHandler $updateTags,
		private readonly GetInvoicePdfQuery $pdf,
		private readonly GetInvoiceSourceQuery $source,
		private readonly PreviewNextNumberQuery $previewNumber,
		private readonly ListContactsQuery $contacts,
		private readonly SaveContactHandler $saveContact,
		private readonly ListPaymentMethodsQuery $paymentMethods,
		private readonly ListBankAccountsQuery $bankAccounts,
		private readonly ListUnitsQuery $units,
		private readonly ListNumberSeriesQuery $numberSeries,
		private readonly FormFactory $forms,
		private readonly \App\Model\Shared\Clock $clock,
		private readonly \App\Application\Vat\ListVatRegistrationsQuery $vatRegistrations,
		private readonly \App\Application\Vat\ListVatRatesQuery $vatRates,
		private readonly \App\Application\Invoice\CreateCorrectionDraftHandler $createCorrection,
	) {
		parent::__construct();
	}


	protected function startup(): void
	{
		parent::startup();
		if (IssuedDocumentKind::tryFrom($this->kind) === null) {
			$this->error();
		}
	}


	protected function beforeRender(): void
	{
		parent::beforeRender();
		$this->template->proforma = $this->kind() === IssuedDocumentKind::PaymentRequest;
		$this->template->correction = $this->kind() === IssuedDocumentKind::Correction;
		$this->template->kindPrefix = $this->kindPrefix();
	}


	private function kind(): IssuedDocumentKind
	{
		return IssuedDocumentKind::tryFrom($this->kind) ?? IssuedDocumentKind::Invoice;
	}


	private function isProforma(): bool
	{
		return $this->kind() === IssuedDocumentKind::PaymentRequest;
	}


	/** klíč textu, který má výzva vlastní (ui.proforma.*, jinak ui.invoice.*) – jen klíče existující v obou sekcích */
	private function text(string $key): string
	{
		return $this->kindPrefix() . $key;
	}


	/** prefix textů podle druhu dokladu (faktura, výzva k úhradě, opravný daňový doklad) */
	private function kindPrefix(): string
	{
		return match ($this->kind()) {
			IssuedDocumentKind::PaymentRequest => 'ui.proforma.',
			IssuedDocumentKind::Correction => 'ui.correction.',
			IssuedDocumentKind::Invoice => 'ui.invoice.',
		};
	}


	// ---------------------------------------------------------------- seznam

	public function renderDefault(): void
	{
		$year = $this->year !== null && ctype_digit($this->year) ? (int) $this->year : null;
		$filter = ['page' => max(1, $this->page), 'limit' => 25, 'year' => $year, 'query' => $this->q ?: null];
		if ($this->sent === 'yes' || $this->sent === 'no') {
			$filter['sent'] = $this->sent === 'yes';
		}
		if ($this->vat !== null && in_array($this->vat, InvoiceInputs::vatModes(), true)) {
			$filter['vatMode'] = $this->vat;
		}
		match ($this->status) {
			'draft', 'cancelled' => $filter['status'] = $this->status,
			'unpaid', 'partially_paid', 'paid', 'overpaid' => $filter['paymentStatus'] = $this->status,
			'overdue' => $filter['overdue'] = true,
			'settled' => $filter['settled'] = true,
			default => null,
		};
		try {
			$this->template->result = $this->listInvoices->handle($this->tenant(), $filter, $this->kind());
		} catch (ValidationFailed) {
			$this->redirect('this', ['status' => null, 'year' => null, 'q' => null, 'sent' => null, 'vat' => null, 'page' => 1]);
		}
		$currentYear = (int) $this->clock->today()->format('Y');
		$this->template->years = range($currentYear, $currentYear - 5);
		$this->redrawControl('list');
	}


	protected function createComponentFilterForm(): Form
	{
		$form = $this->createForm(protect: false);
		$form->setMethod('GET');
		$form->addSelect('status', 'ui.invoice.filter.status', [
			'draft' => 'ui.invoice.status.draft',
			'unpaid' => 'ui.invoice.payment_status.unpaid',
			'partially_paid' => 'ui.invoice.payment_status.partially_paid',
			'paid' => 'ui.invoice.payment_status.paid',
			'overpaid' => 'ui.invoice.payment_status.overpaid',
			'overdue' => 'ui.invoice.overdue',
			'cancelled' => $this->isProforma() ? 'ui.proforma.status.cancelled' : 'ui.invoice.status.cancelled',
		] + ($this->isProforma() ? ['settled' => 'ui.proforma.status.settled'] : []))->setPrompt('ui.invoice.filter.all');
		$currentYear = (int) $this->clock->today()->format('Y');
		$years = array_combine(range($currentYear, $currentYear - 5), range($currentYear, $currentYear - 5));
		$form->addSelect('year', 'ui.invoice.filter.year', $years)->setTranslator(null)
			->setPrompt($this->translator->translate('ui.invoice.filter.all_years'));
		$form->addSelect('sent', 'ui.invoice.filter.sent', ['no' => 'ui.invoice.filter.sent_no', 'yes' => 'ui.invoice.filter.sent_yes'])
			->setPrompt('ui.invoice.filter.all');
		$modes = [];
		foreach (InvoiceInputs::vatModes() as $mode) {
			$modes[$mode] = 'ui.vat.mode.' . $mode;
		}
		$form->addSelect('vat', 'ui.invoice.filter.vat_mode', $modes)->setPrompt('ui.invoice.filter.all');
		$form->addText('q', 'ui.invoice.filter.query')
			->setHtmlAttribute('placeholder', $this->translator->translate('ui.invoice.filter.query_placeholder'))
			->setHtmlAttribute('data-shortcut', 'search');
		// prázdné hodnoty z GET požadavku nejsou platné položky selectů
		$form->setDefaults([
			'status' => in_array($this->status, ['draft', 'unpaid', 'partially_paid', 'paid', 'overpaid', 'overdue', 'cancelled', ...($this->isProforma() ? ['settled'] : [])], true) ? $this->status : null,
			'year' => $this->year !== null && isset($years[(int) $this->year]) ? (int) $this->year : null,
			'q' => $this->q,
			'sent' => in_array($this->sent, ['yes', 'no'], true) ? $this->sent : null,
			'vat' => $this->vat !== null && isset($modes[$this->vat]) ? $this->vat : null,
		]);
		$form->addSubmit('filter', 'ui.invoice.filter.submit');
		$form->onSuccess[] = function (Form $form, array $values): void {
			$this->status = $values['status'] ?: null;
			$this->year = $values['year'] ? (string) $values['year'] : null;
			$this->q = trim((string) $values['q']) ?: null;
			$this->sent = $values['sent'] ?: null;
			$this->vat = $values['vat'] ?: null;
			$this->page = 1;
			$this->isAjax() ? $this->redrawControl('list') : $this->redirect('this');
		};
		return $form;
	}


	// ---------------------------------------------------------------- editor

	public function actionEdit(?int $id = null): void
	{
		if ($id !== null) {
			$invoice = $this->loadInvoice($id);
			if (!$invoice->isEditable()) {
				$this->flash('errors.invoice.edit.locked', 'warning');
				$this->redirect('detail', $id);
			}
		}
	}


	public function renderEdit(?int $id = null): void
	{
		$this->template->invoice = $this->invoice;
		$methods = $this->paymentMethods->handle($this->tenant(), onlyActive: true);
		$this->template->roundingByMethod = array_combine(
			array_map(static fn($m) => (string) $m->id, $methods),
			array_map(static fn($m) => $m->rounding, $methods),
		) ?: [];
		// intervaly registrace k DPH – editor podle nich ukáže stav k DUZP a blok DPH (výpočet dělá server)
		$this->template->vatIntervals = array_map(static fn($r) => ['status' => $r->status, 'from' => $r->validFrom, 'to' => $r->validTo],
			$this->vatRegistrations->handle($this->tenant())->registrations);
		$this->template->vatLabels = array_combine(['none', 'identified', 'payer'], array_map(
			fn(string $s): string => (string) $this->translator->translate('ui.vat.status.' . $s), ['none', 'identified', 'payer'],
		));
		$this->template->vatStatusTemplate = (string) $this->translator->translate('ui.vat.status_at');
		$form = $this->getComponent('invoiceForm');
		// přidání i odebrání položky (multiplier) překreslí jen tabulku položek
		$submitter = $form->isSubmitted();
		if ($this->isAjax() && $submitter !== false && $submitter !== $form['save'] && $submitter !== $form['saveIssue']) {
			$this->redrawControl('items');
		}
	}


	protected function createComponentInvoiceForm(): Form
	{
		$tenant = $this->tenant();
		$form = $this->createForm();
		$contacts = [];
		foreach ($this->contacts->allActive($tenant) as $contact) {
			$contacts[$contact->id] = $contact->name . ($contact->ico !== null ? " ({$contact->ico})" : '');
		}
		$form->addSelect('contactId', 'ui.invoice.form.contact', $contacts)
			->setTranslator(null)
			->setPrompt($this->translator->translate('ui.invoice.form.contact_inline'))
			->checkDefaultValue(false);
		$customer = $form->addContainer('customer');
		$customer->addText('name', 'ui.contact.name')->setMaxLength(255);
		$customer->addText('ico', 'ui.contact.ico')->setMaxLength(8);
		$customer->addText('dic', 'ui.contact.dic')->setMaxLength(14);
		$customer->addText('street', 'ui.contact.street')->setMaxLength(255);
		$customer->addText('city', 'ui.contact.city')->setMaxLength(255);
		$customer->addText('zip', 'ui.contact.zip')->setMaxLength(20);
		$customer->addText('email', 'ui.contact.email')->setMaxLength(255);

		$form->addDate('issueDate', 'ui.invoice.issue_date')->setRequired('validation.required')->setHtmlAttribute('data-issue-date');
		if (!$this->isProforma()) {
			$form->addDate('taxableSupplyDate', 'ui.invoice.taxable_supply_date')->setHtmlAttribute('data-taxable-supply-date')
				->setOption('description', 'ui.vat.form.taxable_supply_date_hint');
		}
		$form->addDate('dueDate', 'ui.invoice.due_date');
		$form->addSelect('vatMode', 'ui.vat.mode.label', [
			'' => 'ui.vat.mode.auto',
			'with_vat' => 'ui.vat.mode.with_vat',
			'reverse_charge' => 'ui.vat.mode.reverse_charge',
			'eu_reverse_charge' => 'ui.vat.mode.eu_reverse_charge',
			'outside_scope' => 'ui.vat.mode.outside_scope',
			'exempt' => 'ui.vat.mode.exempt',
		])->setHtmlAttribute('data-vat-mode')->setHtmlAttribute('x-model', 'vatMode');
		if ($this->kind() === IssuedDocumentKind::Correction) {
			$form->addText('correctionReason', 'ui.correction.reason')->setRequired('validation.required')->setMaxLength(255)
				->setOption('description', 'ui.correction.reason_hint');
		}
		$form->addText('exemptionReason', 'ui.vat.exemption_reason')->setMaxLength(255)
			->setOption('description', 'ui.vat.exemption_reason_hint');
		$vatRates = $this->vatRates->options($this->clock->today(), (string) $this->translator->translate('ui.expense.vat_none'), (string) $this->translator->translate('ui.vat.rate_until'));
		$periodFrom = $form->addDate('periodFrom', 'ui.invoice.period_from')->setOption('description', 'ui.invoice.form.period_hint');
		$form->addDate('periodTo', 'ui.invoice.period_to')
			->addConditionOn($periodFrom, Form::Filled)->setRequired('validation.required');

		$methods = [];
		foreach ($this->paymentMethods->handle($tenant, onlyActive: true) as $method) {
			$methods[$method->id] = $method->label;
		}
		$form->addSelect('paymentMethodId', 'ui.invoice.form.payment_method', $methods)
			->setTranslator(null)
			->setHtmlAttribute('data-payment-method');
		$accounts = [];
		foreach ($this->bankAccounts->handle($tenant, onlyActive: true) as $account) {
			if ($account->type === 'cash') {
				continue; // na fakturu patří bankovní spojení
			}
			$accounts[$account->id] = $account->name . ' – ' . $account->formatted() . ($account->currency !== 'CZK' ? ' (' . $account->currency . ')' : '');
		}
		$form->addSelect('bankAccountId', 'ui.invoice.form.bank_account', $accounts)
			->setPrompt($this->translator->translate('ui.invoice.form.no_bank_account'))
			->setTranslator(null);
		$series = [];
		foreach ($this->numberSeries->handle($tenant, onlyActive: true) as $s) {
			if ($s->documentType === $this->kind) {
				$series[$s->id] = $s->name . ' (' . $s->format . ')';
			}
		}
		$seriesSelect = $form->addSelect('seriesId', 'ui.invoice.form.series', $series)->setTranslator(null);
		$variableSymbol = $form->addText('variableSymbol', 'ui.invoice.variable_symbol')->setMaxLength(10)
			->setOption('description', $this->text('form.variable_symbol_hint'));
		$variableSymbol->addCondition(Form::Filled)->addRule(Form::Pattern, 'validation.digits', '\d{1,10}');
		$issued = $this->invoice !== null && !$this->invoice->isDraft();
		if ($issued) {
			// vystavený doklad: řada a VS se nemění (jen pro čtení, služba hodnoty ignoruje)
			$seriesSelect->setDisabled()->setOmitted();
			$variableSymbol->setDisabled()->setOmitted()->setOption('description', null);
		}
		$form->addText('constantSymbol', 'ui.invoice.constant_symbol')->setMaxLength(10)
			->addCondition(Form::Filled)->addRule(Form::Pattern, 'validation.digits', '\d{1,10}');
		$form->addText('specificSymbol', 'ui.invoice.specific_symbol')->setMaxLength(10)
			->addCondition(Form::Filled)->addRule(Form::Pattern, 'validation.digits', '\d{1,10}');
		$form->addTextArea('noteBefore', 'ui.invoice.note_before', null, 2);
		$form->addTextArea('noteFooter', 'ui.invoice.note_footer', null, 2);

		$form->addSelect('currency', 'ui.invoice.form.currency', array_combine(Currencies::Supported, Currencies::Supported))
			->setTranslator(null)->setDefaultValue('CZK')->setHtmlAttribute('data-currency');
		$form->addText('exchangeRate', 'ui.invoice.form.exchange_rate')->setHtmlAttribute('inputmode', 'decimal')
			->setOption('description', 'ui.invoice.form.exchange_rate_hint')
			->addCondition(Form::Filled)->addRule(Form::Pattern, 'validation.decimal', '\s*\d+([.,]\d{1,6})?\s*');

		$categories = $this->incomeCategoryOptions();
		$form->addSelect('categoryId', 'ui.invoice.form.category', $categories)->setTranslator(null)
			->setPrompt($this->translator->translate('ui.category.none'))->checkDefaultValue(false)
			->setOption('description', 'ui.invoice.form.category_hint');

		$units = [];
		foreach ($this->units->handle($tenant, onlyActive: true) as $unit) {
			$units[$unit->code] = $unit->label;
		}
		$items = new Multiplier(function (Container $item) use ($units, $categories, $vatRates): void {
			$item->addText('name', 'ui.invoice.item.name')->setRequired('validation.required')->setMaxLength(255);
			$item->addText('quantity', 'ui.invoice.item.quantity')->setDefaultValue('1')
				->setRequired('validation.required')
				->setHtmlAttribute('data-item', 'quantity')->setHtmlAttribute('inputmode', 'decimal')
				->addRule(Form::Pattern, 'validation.decimal', '\s*\d+([.,]\d{1,3})?\s*');
			$item->addSelect('unit', 'ui.invoice.item.unit', $units)->setTranslator(null)->checkDefaultValue(false);
			$item->addText('unitPrice', 'ui.invoice.item.unit_price')
				->setRequired('validation.required')
				->setHtmlAttribute('data-item', 'unitPrice')->setHtmlAttribute('inputmode', 'decimal')
				->addRule(Form::Pattern, 'validation.decimal', '\s*-?[\d\s]+([.,]\d{1,2})?\s*');
			$item->addSelect('vatRate', 'ui.expense.vat_rate', $vatRates)->setTranslator(null)->setDefaultValue(array_key_first($vatRates))
				->setHtmlAttribute('data-item', 'vatRate')->checkDefaultValue(false);
			$item->addSelect('categoryId', 'ui.invoice.item.category', $categories)->setTranslator(null)
				->setPrompt($this->translator->translate('ui.invoice.item.category_header'))->checkDefaultValue(false);
		}, 1, InvoiceInputs::MaxItems);
		$form['items'] = $items;
		$items->addCreateButton('ui.invoice.item.add')->addClass('btn btn-sm')->setNoValidate();
		$items->addRemoveButton('ui.invoice.item.remove')->addClass('btn btn-ghost btn-sm text-rose-600')
			// odebrání položky formulář nevaliduje (rozpracované řádky nesmí blokovat)
			->addOnCreateCallback(static fn(\Nette\Forms\Controls\SubmitButton $button) => $button->setValidationScope([]));

		$form->addSubmit('save', $issued ? 'ui.invoice.edit.save_issued' : 'ui.invoice.form.save_draft');
		if (!$issued) {
			$form->addSubmit('saveIssue', 'ui.invoice.form.save_and_issue');
		}
		// živý součet editoru (fetch z invoiceEditor.ts): stejný výpočet jako uložení (preview_invoice_totals), formulář
		// se nevaliduje ani neukládá; chyba vstupu = editor ponechá orientační součet z prohlížeče
		$form->addSubmit('preview')->setValidationScope([])->onClick[] = function () use ($form): void {
			try {
				/** @var array<string, mixed> $values */
				$values = $form->getUntrustedValues('array');
				$totals = $this->previewTotals->handle($this->tenant(), self::toInput($values), $this->kind());
			} catch (ValidationFailed | DomainError) {
				$this->sendJson(['ok' => false]);
			}
			$this->sendJson(['ok' => true, 'totals' => $totals->toArray()]);
		};

		$form->setDefaults($this->invoice !== null ? $this->formDefaults($this->invoice) : [
			'issueDate' => $this->clock->today()->format('Y-m-d'),
			'paymentMethodId' => array_key_first($methods),
			'bankAccountId' => array_key_first($accounts),
			'seriesId' => array_key_first($series),
			'categoryId' => $this->companySettings->handle($tenant)->defaultIncomeCategoryId,
		]);

		// chyby při AJAX odeslání: překreslit celý formulář (jinak by se nezobrazily)
		$form->onError[] = function (): void {
			$this->isAjax() ? $this->redrawControl('formArea') : null;
		};
		$form->onSuccess[] = function (Form $form, array $values): void {
			$input = self::toInput($values);
			if ($this->invoice !== null && !$this->invoice->isDraft()) {
				$input['seriesId'] = $this->invoice->numberSeriesId;
				$input['variableSymbol'] = null;
			}
			try {
				$invoice = $this->invoice === null
					? $this->createDraft->handle($this->tenant(), $input, $this->kind())
					: $this->updateInvoice->handle($this->tenant(), $this->invoice->id, $input, $this->kind());
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form, fieldMap: ['seriesId' => 'seriesId']);
				$this->isAjax() ? $this->redrawControl('formArea') : null;
				return;
			} catch (DomainError $e) {
				$form->addError($this->errors->domain($e), false);
				$this->isAjax() ? $this->redrawControl('formArea') : null;
				return;
			}
			$issue = isset($form['saveIssue']) && $form->isSubmitted() === $form['saveIssue'];
			$this->flash($invoice->isDraft() ? 'ui.invoice.flash.draft_saved' : $this->text('flash.issued_saved'));
			$this->redirect('detail', ['id' => $invoice->id, 'issue' => $issue ? 1 : null]);
		};
		return $form;
	}


	/** dialog „nový kontakt“ v editoru: založí kontakt a překreslí výběr odběratele */
	protected function createComponentContactForm(): Form
	{
		$form = $this->createForm();
		$this->forms->addContactFields($form);
		$form->addSubmit('send', 'ui.contact.create');
		$form->onSuccess[] = function (Form $form, array $values): void {
			try {
				$contact = $this->saveContact->handle($this->tenant(), null, $values);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				$this->redrawControl('contactDialog');
				return;
			}
			$this->flash('ui.contact.flash.created');
			$invoiceForm = $this->getComponent('invoiceForm');
			$select = $invoiceForm['contactId'];
			\assert($select instanceof \Nette\Forms\Controls\SelectBox);
			$select->setItems([$contact->id => $contact->name] + $select->getItems())->setValue($contact->id);
			if ($this->isAjax()) {
				$form->reset();
				$this->redrawControl('contactSelect');
				$this->redrawControl('contactDialog');
				$this->payload->closeDialog = 'contact-dialog';
			} else {
				$this->redirect('this');
			}
		};
		return $form;
	}


	// ---------------------------------------------------------------- detail

	public function actionDetail(int $id, ?int $issue = null): void
	{
		$invoice = $this->loadInvoice($id);
		if (!$invoice->isDraft()) {
			try {
				$this->emailDraft = $this->prepareEmail->handle($this->tenant(), $id, [], $this->kind());
			} catch (DomainError) {
				$this->emailDraft = null;
			}
		}
	}


	public function renderDetail(int $id, ?int $issue = null): void
	{
		$invoice = $this->invoice;
		\assert($invoice !== null);
		$this->template->invoice = $invoice;
		$issueForm = $this->getComponent('issueForm');
		$this->template->openIssue = ($issue === 1 || $issueForm->hasErrors()) && $invoice->isDraft();
		$this->template->audit = $this->getInvoice->audit($this->tenant(), $id, $this->kind());
		$this->template->integrity = $invoice->isDraft() ? null : $this->getInvoice->verifyIntegrity($this->tenant(), $id, $this->kind());
		$this->template->nextNumber = null;
		if ($invoice->isDraft() && $invoice->numberSeriesId !== null) {
			try {
				$this->template->nextNumber = $this->previewNumber->handle($this->tenant(), $invoice->numberSeriesId, $invoice->issueDate)->number;
			} catch (DomainError) {
			}
		}
		$this->template->missingQr = $invoice->showQr && ($invoice->supplier->iban === null || $invoice->supplier->iban === '');
		$this->template->deliveries = $invoice->isDraft() ? [] : $this->deliveries->handle($this->tenant(), $id, withBody: true, kind: $this->kind());
		$this->template->emailDraft = $this->emailDraft;
		$this->template->openSend = !$invoice->isDraft() && $this->getComponent('sendForm')->hasErrors();
		// plátce DPH: daňový doklad do 15 dnů od přijetí platby (stav k datu úhrady), resp. od DUZP u konceptu faktury
		// plátce; zvýrazněno od 12. dne – jen upozornění
		$vatDeadline = null;
		if ($invoice->awaitsInvoice() && $invoice->payments !== []) {
			$paidOn = max(array_map(static fn($p) => $p->paidOn, $invoice->payments));
			if ($this->vatStatusAt($paidOn) === 'payer') {
				$vatDeadline = (new \DateTimeImmutable($paidOn))->modify('+15 days');
			}
		} elseif ($invoice->isDraft() && !$invoice->isProforma() && $invoice->vatMode !== 'none' && $invoice->taxableSupplyDate !== null) {
			$vatDeadline = (new \DateTimeImmutable($invoice->taxableSupplyDate))->modify('+15 days');
		}
		$this->template->vatDeadline = $vatDeadline;
		// opravný daňový doklad jen k vystavené faktuře s DPH
		$this->template->canCorrect = $this->kind() === IssuedDocumentKind::Invoice && $invoice->status === 'issued' && $invoice->vatMode !== 'none';
		// neplátce fakturuje do EU odběrateli s DIČ → povinnost registrace identifikované osoby (jen upozornění)
		$this->template->identificationDuty = $invoice->identificationRequired && $invoice->status !== 'cancelled';
		// opravný doklad: zápočet nevrácené části proti faktuře odběratele
		$this->template->offsetCandidates = $this->kind() === IssuedDocumentKind::Correction ? $this->offsetCorrection->candidates($this->tenant(), $id) : [];
		$this->template->openOffset = $this->kind() === IssuedDocumentKind::Correction && $this->getComponent('offsetForm')->hasErrors();
		$this->template->vatDeadlineNear = $vatDeadline !== null && $this->clock->today() >= $vatDeadline->modify('-3 days');
		$this->template->blockingReason = $invoice->awaitsInvoice() ? $this->invoiceFromProforma->blockingReasonFor($this->tenant(), $id) : null;
		$this->template->openInvoice = $invoice->isProforma() && $this->getComponent('invoiceFromProformaForm')->hasErrors();
	}


	// ---------------------------------------------------------------- odeslání a zámek

	/** dialog odeslání e-mailem: předvyplněno ze šablony podle stavu, změna šablony text načte znovu (tlačítko reload) */
	protected function createComponentSendForm(): Form
	{
		$form = $this->createForm();
		$draft = $this->emailDraft;
		$types = [];
		foreach ($draft === null ? [] : $draft->allowedTemplates as $type) {
			$types[$type] = 'ui.invoice.template_type.' . $type;
		}
		$form->addSelect('templateType', 'ui.invoice.send.template', $types)->setHtmlAttribute('data-testid', 'send-template');
		$form->addText('to', 'ui.invoice.send.to')->setRequired('validation.required')->setOption('description', 'ui.invoice.send.to_hint');
		$form->addText('cc', 'ui.invoice.send.cc');
		$form->addText('bcc', 'ui.invoice.send.bcc');
		$form->addText('subject', 'ui.invoice.send.subject')->setRequired('validation.required')->setMaxLength(255);
		$form->addTextArea('bodyHtml', 'ui.invoice.send.body_html', null, 10)->setRequired('validation.required')
			->setHtmlAttribute('class', 'font-mono text-xs')->setHtmlAttribute('data-html-editor', 'compact');
		$form->addTextArea('bodyText', 'ui.invoice.send.body_text', null, 5)->setOption('description', 'ui.invoice.send.body_text_hint')->setHtmlAttribute('class', 'font-mono text-xs');
		$form->addCheckbox('attachPdf', $this->text('send.attach_pdf'));
		$form->addSubmit('reload', 'ui.invoice.send.reload')->setValidationScope(['templateType']);
		$form->addSubmit('send', 'ui.invoice.send.submit')->setOption('primary', true);
		if ($draft !== null) {
			$form->setDefaults([
				'templateType' => $draft->templateType,
				'to' => implode(', ', $draft->to),
				'subject' => $draft->subject,
				'bodyHtml' => $draft->bodyHtml,
				'bodyText' => $draft->bodyText,
				'attachPdf' => $draft->attachPdf,
			]);
		}
		$form->onSuccess[] = function (Form $form, array $values): void {
			$id = $this->invoiceId();
			if ($form->isSubmitted() === $form['reload']) {
				try {
					$draft = $this->prepareEmail->handle($this->tenant(), $id, ['templateType' => $values['templateType']], $this->kind());
				} catch (DomainError $e) {
					$form->addError($this->errors->domain($e), false);
					return;
				}
				$form->setValues(['subject' => $draft->subject, 'bodyHtml' => $draft->bodyHtml, 'bodyText' => $draft->bodyText, 'attachPdf' => $draft->attachPdf]);
				$this->isAjax() ? $this->redrawControl('sendDialog') : null;
				return;
			}
			$list = static fn(string $value): array => array_values(array_filter(array_map('trim', preg_split('~[,;\s]+~', $value) ?: [])));
			try {
				$delivery = $this->sendEmail->handle($this->tenant(), $id, [
					'templateType' => $values['templateType'],
					'to' => $list((string) $values['to']),
					'cc' => $list((string) $values['cc']),
					'bcc' => $list((string) $values['bcc']),
					'subject' => $values['subject'],
					'bodyHtml' => $values['bodyHtml'],
					'bodyText' => $values['bodyText'],
					'attachPdf' => (bool) $values['attachPdf'],
				], $this->kind());
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				$delivery = null;
			} catch (DomainError $e) {
				// MailSendFailed (SMTP), mail.duplicate, šablona nepovolená pro stav …
				$form->addError($this->errors->domain($e), false);
				$delivery = null;
			}
			if ($delivery === null) {
				// AJAX formulář: bez překreslení by se chyba nezobrazila (dialog zůstává otevřený)
				$this->isAjax() ? $this->redrawControl('sendDialog') : null;
				return;
			}
			$this->flash('ui.invoice.flash.email_sent', 'success', ['to' => implode(', ', $delivery->recipients)]);
			$this->redirect('detail', $id);
		};
		return $form;
	}


	protected function createComponentMarkSentForm(): Form
	{
		$form = $this->createForm();
		$form->addDate('sentAt', 'ui.invoice.mark_sent.sent_at')->setRequired('validation.required')->setDefaultValue($this->clock->today()->format('Y-m-d'));
		$form->addText('note', 'ui.invoice.mark_sent.note')->setMaxLength(255);
		$form->addSubmit('send', 'ui.invoice.mark_sent.confirm');
		$form->onSuccess[] = function (Form $form, array $values): void {
			$id = $this->invoiceId();
			try {
				$this->markSent->handle($this->tenant(), $id, [
					'sentAt' => $values['sentAt'] instanceof \DateTimeInterface ? $values['sentAt']->format('Y-m-d') : null,
					'note' => $values['note'],
				], $this->kind());
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				return;
			} catch (DomainError $e) {
				$form->addError($this->errors->domain($e), false);
				return;
			}
			$this->flash($this->text('flash.marked_sent'));
			$this->redirect('detail', $id);
		};
		return $form;
	}


	protected function createComponentUnlockForm(): Form
	{
		$form = $this->createForm();
		$form->addText('reason', 'ui.invoice.unlock.reason')->setMaxLength(255);
		$form->addSubmit('send', 'ui.invoice.unlock.confirm')->setOption('danger', true);
		$form->onSuccess[] = function (Form $form, array $values): void {
			$id = $this->invoiceId();
			try {
				$this->unlock->handle($this->tenant(), $id, (string) $values['reason'], $this->kind());
			} catch (DomainError $e) {
				$form->addError($this->errors->domain($e), false);
				return;
			}
			$this->flash($this->text('flash.unlocked'));
			$this->redirect('edit', $id);
		};
		return $form;
	}


	public function handleRefreshSupplier(): void
	{
		try {
			$this->refreshSupplier->handle($this->tenant(), $this->invoiceId(), $this->kind());
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash('ui.invoice.flash.supplier_refreshed');
		$this->redirect('this');
	}




	protected function createComponentIssueForm(): Form
	{
		$form = $this->createForm();
		$form->addText('manualNumber', 'ui.invoice.issue.manual_number')
			->setOption('description', $this->text('issue.manual_number_hint'))
			->setMaxLength(20);
		$form->addSubmit('send', $this->text('issue.confirm'));
		$form->onSuccess[] = function (Form $form, array $values): void {
			$id = $this->invoiceId();
			try {
				$invoice = $this->issue->handle($this->tenant(), $id, trim((string) $values['manualNumber']) ?: null, $this->kind());
			} catch (DomainError $e) {
				$form->addError($this->errors->domain($e), false);
				return;
			}
			$this->flash($this->text('flash.issued'), 'success', ['number' => $invoice->number]);
			$this->redirect('detail', ['id' => $id, 'issue' => null]);
		};
		return $form;
	}


	protected function createComponentPaymentForm(): Form
	{
		$form = $this->createForm();
		$form->addDate('paidOn', 'ui.payment.paid_on')->setRequired('validation.required')->setDefaultValue($this->clock->today()->format('Y-m-d'));
		$form->addText('amount', 'ui.payment.amount')->setRequired('validation.required')
			->setHtmlAttribute('inputmode', 'decimal')
			->addRule(Form::Pattern, 'validation.decimal', '\s*[\d\s]+([.,]\d{1,2})?\s*');
		if ($this->invoice !== null && $this->invoice->currency !== 'CZK') {
			// doklad v cizí měně: skutečně připsaná částka v Kč (CZK účet), jinak přepočet kurzem ČNB ke dni úhrady
			$form->addText('nativeAmount', 'ui.payment.native_amount')->setHtmlAttribute('inputmode', 'decimal')
				->setOption('description', 'ui.payment.native_amount_hint')
				->addCondition(Form::Filled)->addRule(Form::Pattern, 'validation.decimal', '\s*[\d\s]+([.,]\d{1,2})?\s*');
		}
		$accounts = [];
		foreach ($this->bankAccounts->handle($this->tenant(), onlyActive: true) as $account) {
			$accounts[$account->id] = $account->name . ' – ' . $account->formatted() . ($account->currency !== 'CZK' ? ' (' . $account->currency . ')' : '');
		}
		$form->addSelect('bankAccountId', 'ui.payment.bank_account', $accounts)
			->setPrompt($this->translator->translate('ui.payment.no_bank_account'))->setTranslator(null);
		$form->addText('note', 'ui.payment.note')->setMaxLength(255);
		$form->addSubmit('send', 'ui.payment.record');
		if ($this->invoice !== null) {
			$form->setDefaults(['amount' => str_replace('.', ',', $this->invoice->remainingAmount), 'bankAccountId' => $this->invoice->bankAccountId]);
		}
		$form->onSuccess[] = function (Form $form, array $values): void {
			try {
				$invoice = $this->recordPayment->handle($this->tenant(), $this->invoiceId(), [
					'paidOn' => $values['paidOn'] instanceof \DateTimeInterface ? $values['paidOn']->format('Y-m-d') : null,
					'amount' => self::decimal((string) $values['amount']),
					'nativeAmount' => trim((string) ($values['nativeAmount'] ?? '')) !== '' ? self::decimal((string) $values['nativeAmount']) : null,
					'bankAccountId' => $values['bankAccountId'],
					'note' => $values['note'],
				], $this->kind());
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				return;
			} catch (DomainError $e) {
				$form->addError($this->errors->domain($e), false);
				return;
			}
			$this->flashPayment($invoice);
			$this->redirect('detail', $invoice->id);
		};
		return $form;
	}


	/** zápočet opravného dokladu proti faktuře téhož odběratele (dvě platby s poznámkou, bez pohybu peněz) */
	protected function createComponentOffsetForm(): Form
	{
		$form = $this->createForm();
		$options = [];
		$id = $this->getParameter('id');
		if ($this->kind() === IssuedDocumentKind::Correction && $id !== null) {
			foreach ($this->offsetCorrection->candidates($this->tenant(), (int) $id) as $c) {
				$options[$c->id] = $this->translator->translate('ui.correction.offset.option', [
					'number' => (string) $c->number,
					'remaining' => $this->money->format($c->remainingAmount, $c->currency),
				]) . ($c->original ? ' – ' . $this->translator->translate('ui.correction.offset.original') : '');
			}
		}
		$form->addSelect('invoiceId', 'ui.correction.offset.invoice', $options)->setRequired('validation.required')->setTranslator(null)
			->setHtmlAttribute('data-testid', 'offset-invoice');
		$form->addText('amount', 'ui.correction.offset.amount')->setHtmlAttribute('inputmode', 'decimal')
			->setOption('description', 'ui.correction.offset.amount_hint')
			->addCondition(Form::Filled)->addRule(Form::Pattern, 'validation.decimal', '\s*[\d\s]+([.,]\d{1,2})?\s*');
		$form->addDate('offsetOn', 'ui.correction.offset.date')->setRequired('validation.required')->setDefaultValue($this->clock->today()->format('Y-m-d'));
		$form->addSubmit('send', 'ui.correction.offset.confirm');
		$form->onSuccess[] = function (Form $form, array $values): void {
			try {
				$this->offsetCorrection->handle($this->tenant(), $this->invoiceId(), [
					'invoiceId' => (int) $values['invoiceId'],
					'amount' => trim((string) $values['amount']) !== '' ? self::decimal((string) $values['amount']) : null,
					'offsetOn' => $values['offsetOn'] instanceof \DateTimeInterface ? $values['offsetOn']->format('Y-m-d') : null,
				]);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				return;
			} catch (DomainError $e) {
				$form->addError($this->errors->domain($e), false);
				return;
			}
			$this->flash('ui.correction.flash.offset');
			$this->redirect('detail', $this->invoiceId());
		};
		return $form;
	}


	/** založení opravného daňového dokladu k faktuře – koncept a přechod do editoru */
	protected function createComponentCorrectionForm(): Form
	{
		$form = $this->createForm();
		$form->addText('reason', 'ui.correction.reason')->setRequired('validation.required')->setMaxLength(255)
			->setOption('description', 'ui.correction.reason_hint');
		$form->addSubmit('send', 'ui.correction.action');
		$form->onSuccess[] = function (Form $form, array $values): void {
			try {
				$draft = $this->createCorrection->handle($this->tenant(), $this->invoiceId(), ['reason' => $values['reason']]);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				return;
			} catch (DomainError $e) {
				$form->addError($this->errors->domain($e), false);
				return;
			}
			$this->flash('ui.correction.flash.created');
			$this->redirect('edit', ['id' => $draft->id, 'kind' => 'correction']);
		};
		return $form;
	}


	protected function createComponentCancelForm(): Form
	{
		$form = $this->createForm();
		$reason = $form->addTextArea('reason', $this->text('cancel.reason'), null, 3)->setMaxLength(255);
		if (!$this->isProforma()) {
			$reason->setRequired('validation.required'); // výzva se ruší bez opravného dokladu, důvod nepovinný
		}
		$form->addSubmit('send', $this->text('cancel.confirm'))->setOption('danger', true);
		$form->onSuccess[] = function (Form $form, array $values): void {
			try {
				$this->cancel->handle($this->tenant(), $this->invoiceId(), (string) $values['reason'], $this->kind());
			} catch (DomainError $e) {
				$form->addError($this->errors->domain($e), false);
				return;
			}
			$this->flash($this->text('flash.cancelled'));
			$this->redirect('detail', $this->invoiceId());
		};
		return $form;
	}


	protected function createComponentMetaForm(): Form
	{
		$form = $this->createForm();
		$form->addTextArea('internalNote', 'ui.invoice.internal_note', null, 3);
		$form->addText('tags', 'ui.invoice.tags')->setOption('description', 'ui.invoice.tags_hint');
		$form->addSelect('categoryId', 'ui.invoice.form.category', $this->incomeCategoryOptions())->setTranslator(null)
			->setPrompt($this->translator->translate('ui.category.none'))->checkDefaultValue(false)
			->setOption('description', $this->text('detail.category_hint'));
		$form->addSubmit('send', 'ui.common.save');
		if ($this->invoice !== null) {
			$form->setDefaults(['internalNote' => $this->invoice->internalNote, 'tags' => implode(', ', $this->invoice->tags), 'categoryId' => $this->invoice->categoryId]);
		}
		$form->onSuccess[] = function (Form $form, array $values): void {
			$id = $this->invoiceId();
			try {
				$this->updateNote->handle($this->tenant(), $id, (string) $values['internalNote'], $this->kind());
				$this->updateTags->handle($this->tenant(), $id, array_values(array_filter(array_map('trim', explode(',', (string) $values['tags'])))), $this->kind());
				if ($this->invoice !== null && $values['categoryId'] !== $this->invoice->categoryId) {
					$this->updateCategories->handle($this->tenant(), $id, ['categoryId' => $values['categoryId']], $this->kind());
				}
			} catch (DomainError $e) {
				$this->failWith($e, 'detail', ['id' => $id]);
			}
			$this->flash('ui.invoice.flash.meta_saved');
			$this->redirect('detail', $id);
		};
		return $form;
	}


	public function handleMarkPaid(): void
	{
		try {
			$invoice = $this->recordPayment->markAsPaid($this->tenant(), $this->invoiceId(), $this->kind());
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$invoice->isProforma() ? $this->flashPayment($invoice) : $this->flash('ui.payment.flash.marked_paid');
		$this->redirect('this');
	}


	public function handleDeletePayment(int $paymentId): void
	{
		try {
			$this->deletePayment->handle($this->tenant(), $paymentId, $this->invoiceId(), $this->kind());
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash('ui.payment.flash.deleted');
		$this->redirect('this');
	}


	public function handleDelete(): void
	{
		$number = $this->invoice !== null && !$this->invoice->isDraft() ? (string) $this->invoice->number : null;
		try {
			$this->deleteInvoice->handle($this->tenant(), $this->invoiceId(), $this->kind());
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$number !== null
			? $this->flash($this->text('flash.issued_deleted'), 'success', ['number' => $number])
			: $this->flash('ui.invoice.flash.deleted');
		$this->redirect('default');
	}


	/** výsledek platby: u výzvy i informace o faktuře, která po úplné úhradě vznikla (nebo nevznikla) */
	private function flashPayment(InvoiceDto $document): void
	{
		if ($document->isProforma() && $document->isSettled()) {
			$this->flash('ui.proforma.flash.paid_invoiced', 'success', ['number' => (string) $document->relatedDocumentNumber]);
		} elseif ($document->awaitsInvoice()) {
			$this->flash('ui.proforma.flash.paid_no_invoice', 'warning');
		} elseif ($document->paymentStatus === 'overpaid') {
			$this->flash('ui.payment.flash.overpaid', 'warning');
		} else {
			$this->flash('ui.payment.flash.recorded');
		}
	}


	/** ruční faktura k výzvě (i po částečné úhradě a před úhradou) */
	protected function createComponentInvoiceFromProformaForm(): Form
	{
		$form = $this->createForm();
		$form->addDate('issueDate', 'ui.proforma.invoice.issue_date')->setRequired('validation.required')
			->setDefaultValue($this->clock->today()->format('Y-m-d'))->setOption('description', 'ui.proforma.invoice.issue_date_hint');
		$form->addSubmit('send', 'ui.proforma.invoice.confirm');
		$form->onSuccess[] = function (Form $form, array $values): void {
			try {
				$invoice = $this->invoiceFromProforma->handle($this->tenant(), $this->invoiceId(), [
					'issueDate' => $values['issueDate'] instanceof \DateTimeInterface ? $values['issueDate']->format('Y-m-d') : null,
				]);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				return;
			} catch (DomainError $e) {
				$form->addError($this->errors->domain($e), false);
				return;
			}
			$this->flash('ui.proforma.flash.invoice_issued', 'success', ['number' => (string) $invoice->number]);
			$this->redirect('detail', ['id' => $invoice->id, 'kind' => IssuedDocumentKind::Invoice->value]);
		};
		return $form;
	}


	// ---------------------------------------------------------------- PDF

	/** původní soubor importované faktury (ISDOC …) */
	public function actionSource(int $id): void
	{
		try {
			$file = $this->source->handle($this->tenant(), $id);
		} catch (DomainError $e) {
			$this->failWith($e, 'detail', ['id' => $id]);
		}
		$this->sendResponse(new CallbackResponse(static function (IRequest $request, IResponse $response) use ($file): void {
			$response->setContentType($file->mimeType);
			$response->setHeader('Content-Disposition', 'attachment; filename="' . addcslashes($file->filename, '"\\') . '"');
			$response->setHeader('Content-Length', (string) strlen($file->content));
			$response->setHeader('Cache-Control', 'private, no-store');
			echo $file->content;
		}));
	}


	public function actionPdf(int $id, bool $download = false): void
	{
		try {
			$file = $this->pdf->handle($this->tenant(), $id, $this->kind());
		} catch (DomainError $e) {
			$this->failWith($e, 'default');
		}
		$this->sendResponse(new CallbackResponse(static function (IRequest $request, IResponse $response) use ($file, $download): void {
			$response->setContentType('application/pdf');
			$response->setHeader('Content-Disposition', ($download ? 'attachment' : 'inline') . '; filename="' . addcslashes($file->filename, '"\\') . '"');
			$response->setHeader('Content-Length', (string) strlen($file->content));
			$response->setHeader('Cache-Control', 'private, no-store');
			echo $file->content;
		}));
	}


	// ---------------------------------------------------------------- pomocné

	private function loadInvoice(int $id): InvoiceDto
	{
		try {
			return $this->invoice = $this->getInvoice->handle($this->tenant(), $id, $this->kind());
		} catch (DomainError $e) {
			$this->failWith($e, 'default');
		}
	}


	private function invoiceId(): int
	{
		return $this->invoice !== null ? $this->invoice->id : (int) $this->getParameter('id');
	}


	/** @return array<string, mixed> */
	private function formDefaults(InvoiceDto $invoice): array
	{
		$items = [];
		foreach ($invoice->items as $item) {
			$items[] = [
				'name' => $item->name,
				'quantity' => str_replace('.', ',', $item->quantity),
				'unit' => $item->unit,
				'unitPrice' => str_replace('.', ',', $item->unitPrice),
				'categoryId' => $item->categoryId,
				'vatRate' => $item->vatRate === null ? ($invoice->vatMode === 'with_vat' ? 'none' : null) : (string) (int) (float) $item->vatRate,
			];
		}
		return [
			'taxableSupplyDate' => $invoice->taxableSupplyDate,
			'vatMode' => $invoice->vatMode === 'none' ? '' : $invoice->vatMode,
			'exemptionReason' => $invoice->exemptionReason,
			'correctionReason' => $invoice->correctionReason,
			'contactId' => $invoice->contactId,
			'customer' => $invoice->contactId === null ? $invoice->customer->toArray() : [],
			'issueDate' => $invoice->issueDate,
			'dueDate' => $invoice->dueDate,
			'periodFrom' => $invoice->periodFrom,
			'periodTo' => $invoice->periodTo,
			'paymentMethodId' => $invoice->paymentMethodId,
			'bankAccountId' => $invoice->bankAccountId,
			'seriesId' => $invoice->numberSeriesId,
			'variableSymbol' => $invoice->variableSymbol,
			'constantSymbol' => $invoice->constantSymbol,
			'specificSymbol' => $invoice->specificSymbol,
			'noteBefore' => $invoice->noteBefore,
			'noteFooter' => $invoice->noteFooter,
			'categoryId' => $invoice->categoryId,
			'currency' => $invoice->currency,
			'exchangeRate' => $invoice->currency === 'CZK' ? null : str_replace('.', ',', rtrim(rtrim($invoice->exchangeRate, '0'), '.')),
			'items' => $items ?: [['quantity' => '1']],
		];
	}


	/**
	 * Hodnoty formuláře → InvoiceInput služby (adaptér: desetinná čárka → tečka, data → ISO).
	 * @param array<string, mixed> $values
	 * @return array<string, mixed>
	 */
	private static function toInput(array $values): array
	{
		$items = [];
		foreach ((array) $values['items'] as $item) {
			$items[] = [
				'name' => $item['name'],
				'quantity' => self::decimal((string) $item['quantity']),
				'unit' => $item['unit'],
				'unitPrice' => self::decimal((string) $item['unitPrice']),
				'categoryId' => $item['categoryId'] ?? null,
				'vatRate' => isset($item['vatRate']) && $item['vatRate'] !== '' ? (string) $item['vatRate'] : null,
			];
		}
		$date = static fn(mixed $d): ?string => $d instanceof \DateTimeInterface ? $d->format('Y-m-d') : null;
		return [
			'taxableSupplyDate' => $date($values['taxableSupplyDate'] ?? null),
			'vatMode' => ($values['vatMode'] ?? '') !== '' ? $values['vatMode'] : null,
			'exemptionReason' => ($values['exemptionReason'] ?? '') !== '' ? $values['exemptionReason'] : null,
			'correctionReason' => $values['correctionReason'] ?? null,
			'contactId' => $values['contactId'],
			'customer' => $values['contactId'] === null ? (array) $values['customer'] : null,
			'issueDate' => $date($values['issueDate']),
			'dueDate' => $date($values['dueDate']),
			'periodFrom' => $date($values['periodFrom']),
			'periodTo' => $date($values['periodTo']),
			'paymentMethodId' => $values['paymentMethodId'],
			'bankAccountId' => $values['bankAccountId'],
			'seriesId' => $values['seriesId'] ?? null,
			'variableSymbol' => $values['variableSymbol'] ?? null,
			'constantSymbol' => $values['constantSymbol'],
			'specificSymbol' => $values['specificSymbol'],
			'noteBefore' => $values['noteBefore'],
			'noteFooter' => $values['noteFooter'],
			'categoryId' => $values['categoryId'] ?? null,
			'currency' => $values['currency'] ?? 'CZK',
			'exchangeRate' => ($values['currency'] ?? 'CZK') !== 'CZK' && trim((string) ($values['exchangeRate'] ?? '')) !== '' ? self::decimal((string) $values['exchangeRate']) : null,
			'items' => $items,
		];
	}


	/**
	 * kategorie příjmu pro select (seskupené podle skupin); přiřazené neaktivní kategorie upravované faktury zůstanou
	 * @return array<int|string, string|array<int, string>>
	 */
	private function incomeCategoryOptions(): array
	{
		$keep = $this->invoice !== null ? [$this->invoice->categoryId, ...array_map(static fn($i) => $i->categoryId, $this->invoice->items)] : [];
		return CategoryOptions::build($this->categories->handle($this->tenant(), ['direction' => 'income']), $keep);
	}


	/** „1 234,50“ → „1234.50“ */
	public static function decimal(string $value): string
	{
		return str_replace([' ', "\u{00A0}", ','], ['', '', '.'], trim($value));
	}


	/** stav vůči DPH k datu YYYY-MM-DD podle registrací firmy (none / identified / payer) */
	private function vatStatusAt(string $day): string
	{
		foreach ($this->vatRegistrations->handle($this->tenant())->registrations as $r) {
			if ($r->validFrom <= $day && ($r->validTo === null || $day <= $r->validTo)) {
				return $r->status;
			}
		}
		return 'none';
	}

}
