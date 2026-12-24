<?php

declare(strict_types=1);

namespace App\Presentation\Recurring;

use App\Application\Company\ListBankAccountsQuery;
use App\Application\Company\ListPaymentMethodsQuery;
use App\Application\Company\ListUnitsQuery;
use App\Application\Contact\ListContactsQuery;
use App\Application\Currency\Currencies;
use App\Application\Finance\ListCategoriesQuery;
use App\Application\Invoice\GetInvoiceQuery;
use App\Application\Invoice\InvoiceInputs;
use App\Application\Invoice\IssuedDocumentKind;
use App\Application\NumberSeries\ListNumberSeriesQuery;
use App\Application\Recurring\IssueRecurringDocumentHandler;
use App\Application\Recurring\ListRecurringDocumentsQuery;
use App\Application\Recurring\RecurringDocumentDto;
use App\Application\Recurring\RecurringScheduleHandler;
use App\Application\Recurring\SaveRecurringDocumentHandler;
use App\Application\Shared\ValidationFailed;
use App\Model\Recurring\PeriodPlaceholders;
use App\Model\Shared\DomainError;
use App\Presentation\Invoice\InvoicePresenter;
use App\Presentation\UI\CategoryOptions;
use App\Presentation\UI\SecuredPresenter;
use Contributte\FormMultiplier\Multiplier;
use Nette\Application\UI\Form;
use Nette\Forms\Container;


/**
 * Pravidelné doklady (předplatné): seznam šablon, editor (odběratel, typ výstupu, položky se symboly období, plán),
 * detail s náhledem příštích období, vystavenými doklady a akcemi (vystavit nyní, přeskočit, pozastavit, smazat).
 */
final class RecurringPresenter extends SecuredPresenter
{
	private ?RecurringDocumentDto $item = null;


	public function __construct(
		private readonly ListRecurringDocumentsQuery $list,
		private readonly SaveRecurringDocumentHandler $save,
		private readonly RecurringScheduleHandler $schedule,
		private readonly IssueRecurringDocumentHandler $issue,
		private readonly GetInvoiceQuery $getInvoice,
		private readonly ListContactsQuery $contacts,
		private readonly ListPaymentMethodsQuery $paymentMethods,
		private readonly ListBankAccountsQuery $bankAccounts,
		private readonly ListUnitsQuery $units,
		private readonly ListNumberSeriesQuery $numberSeries,
		private readonly ListCategoriesQuery $categories,
		private readonly \App\Model\Shared\Clock $clock,
		private readonly \App\Application\Vat\ListVatRegistrationsQuery $vatRegistrations,
		private readonly \App\Application\Vat\ListVatRatesQuery $vatRates,
	) {
		parent::__construct();
	}


	public function renderDefault(): void
	{
		$this->template->items = $this->list->handle($this->tenant());
	}


	// ---------------------------------------------------------------- editor

	/** @param int|null $from doklad, ze kterého se šablona předvyplní („Vytvořit pravidelný doklad“) */
	public function actionEdit(?int $id = null, ?int $from = null, ?string $kind = null): void
	{
		if ($id !== null) {
			$this->item = $this->load($id);
		}
	}


	public function renderEdit(?int $id = null): void
	{
		$this->template->item = $this->item;
		$this->template->placeholders = PeriodPlaceholders::Names;
		$this->template->withVat = $this->hasVat();
		$form = $this->getComponent('templateForm');
		$submitter = $form->isSubmitted();
		if ($this->isAjax() && $submitter !== false && $submitter !== $form['send']) {
			$this->redrawControl('items');
		}
	}


	protected function createComponentTemplateForm(): Form
	{
		$tenant = $this->tenant();
		$form = $this->createForm();
		$form->addText('name', 'ui.recurring.form.name')->setRequired('validation.required')->setMaxLength(255);
		$contacts = [];
		foreach ($this->contacts->allActive($tenant) as $contact) {
			$contacts[$contact->id] = $contact->name . ($contact->ico !== null ? " ({$contact->ico})" : '');
		}
		$form->addSelect('contactId', 'ui.recurring.form.contact', $contacts)->setTranslator(null)
			->setPrompt($this->translator->translate('ui.recurring.form.contact_prompt'))->setRequired('validation.required')->checkDefaultValue(false);
		$form->addSelect('outputType', 'ui.recurring.form.output_type', [
			'proforma' => 'ui.recurring.output.proforma',
			'invoice' => 'ui.recurring.output.invoice',
		])->setOption('description', 'ui.recurring.form.output_type_hint');
		$series = [];
		foreach ($this->numberSeries->handle($tenant, onlyActive: true) as $s) {
			if (in_array($s->documentType, ['invoice', 'proforma'], true) && $s->direction === 'issued') {
				$series[$s->id] = $s->name . ' (' . $s->format . ')';
			}
		}
		$form->addSelect('seriesId', 'ui.recurring.form.series', $series)->setTranslator(null)
			->setPrompt($this->translator->translate('ui.recurring.form.series_default'))->checkDefaultValue(false);
		$form->addSelect('intervalCount', 'ui.recurring.form.interval', [
			1 => 'ui.recurring.interval.1', 3 => 'ui.recurring.interval.3', 6 => 'ui.recurring.interval.6', 12 => 'ui.recurring.interval.12', 24 => 'ui.recurring.interval.24',
		])->setDefaultValue(1);
		$form->addDate('startsOn', 'ui.recurring.form.starts_on')->setRequired('validation.required')->setOption('description', 'ui.recurring.form.starts_on_hint');
		$form->addDate('endsOn', 'ui.recurring.form.ends_on');
		$form->addInteger('maxOccurrences', 'ui.recurring.form.max_occurrences')->setNullable()
			->addCondition(Form::Filled)->addRule(Form::Min, 'validation.positive', 1);
		$form->addSelect('billInArrears', 'ui.recurring.form.timing', [0 => 'ui.recurring.timing.advance', 1 => 'ui.recurring.timing.arrears'])->setDefaultValue(0);
		$form->addInteger('issueOffsetDays', 'ui.recurring.form.offset')->setDefaultValue(0)->setOption('description', 'ui.recurring.form.offset_hint')
			->addRule(Form::Range, 'validation.range', [0, 365]);
		$form->addSelect('issueMode', 'ui.recurring.form.issue_mode', [
			'issue' => 'ui.recurring.mode.issue',
			'issue_and_send' => 'ui.recurring.mode.issue_and_send',
			'draft' => 'ui.recurring.mode.draft',
		]);
		$form->addInteger('dueDays', 'ui.recurring.form.due_days')->setNullable()->setOption('description', 'ui.recurring.form.due_days_hint')
			->addCondition(Form::Filled)->addRule(Form::Range, 'validation.range', [0, 365]);
		$form->addSelect('currency', 'ui.invoice.form.currency', array_combine(Currencies::Supported, Currencies::Supported))->setTranslator(null)->setDefaultValue('CZK');
		$methods = [];
		foreach ($this->paymentMethods->handle($tenant, onlyActive: true) as $method) {
			$methods[$method->id] = $method->label;
		}
		$form->addSelect('paymentMethodId', 'ui.invoice.form.payment_method', $methods)->setTranslator(null)
			->setPrompt($this->translator->translate('ui.recurring.form.default'))->checkDefaultValue(false);
		$accounts = [];
		foreach ($this->bankAccounts->handle($tenant, onlyActive: true) as $account) {
			if ($account->type !== 'cash') {
				$accounts[$account->id] = $account->name . ' – ' . $account->formatted();
			}
		}
		$form->addSelect('bankAccountId', 'ui.invoice.form.bank_account', $accounts)->setTranslator(null)
			->setPrompt($this->translator->translate('ui.recurring.form.default'))->checkDefaultValue(false);
		$categories = CategoryOptions::build($this->categories->handle($tenant, ['direction' => 'income']), [$this->item?->categoryId]);
		$form->addSelect('categoryId', 'ui.invoice.form.category', $categories)->setTranslator(null)
			->setPrompt($this->translator->translate('ui.category.none'))->checkDefaultValue(false);
		$form->addTextArea('noteBefore', 'ui.invoice.note_before', null, 2);
		$form->addTextArea('noteFooter', 'ui.invoice.note_footer', null, 2);
		$withVat = $this->hasVat();
		$withVat && $form->addSelect('vatMode', 'ui.vat.mode.label', [
			'' => 'ui.vat.mode.auto',
			'with_vat' => 'ui.vat.mode.with_vat',
			'reverse_charge' => 'ui.vat.mode.reverse_charge',
			'eu_reverse_charge' => 'ui.vat.mode.eu_reverse_charge',
			'outside_scope' => 'ui.vat.mode.outside_scope',
			'exempt' => 'ui.vat.mode.exempt',
		])->setOption('description', 'ui.vat.recurring_hint');
		$vatRates = ['' => (string) $this->translator->translate('ui.vat.rate_default')]
			+ $this->vatRates->options($this->clock->today(), (string) $this->translator->translate('ui.expense.vat_none'), (string) $this->translator->translate('ui.vat.rate_until'));

		$units = [];
		foreach ($this->units->handle($tenant, onlyActive: true) as $unit) {
			$units[$unit->code] = $unit->label;
		}
		$items = new Multiplier(function (Container $item) use ($units, $vatRates, $withVat): void {
			$item->addText('name', 'ui.invoice.item.name')->setRequired('validation.required')->setMaxLength(255);
			$item->addText('quantity', 'ui.invoice.item.quantity')->setDefaultValue('1')->setRequired('validation.required')
				->addRule(Form::Pattern, 'validation.decimal', '\s*\d+([.,]\d{1,3})?\s*');
			$item->addSelect('unit', 'ui.invoice.item.unit', $units)->setTranslator(null)->checkDefaultValue(false);
			$item->addText('unitPrice', 'ui.invoice.item.unit_price')->setRequired('validation.required')
				->addRule(Form::Pattern, 'validation.decimal', '\s*-?[\d\s]+([.,]\d{1,2})?\s*');
			// sazby jen firmě s registrací k DPH (skryté pole by nesmělo nést chybu validace)
			$withVat && $item->addSelect('vatRate', 'ui.expense.vat_rate', $vatRates)->setTranslator(null)->checkDefaultValue(false);
		}, 1, InvoiceInputs::MaxItems);
		$form['items'] = $items;
		$items->addCreateButton('ui.invoice.item.add')->addClass('btn btn-sm')->setNoValidate();
		$items->addRemoveButton('ui.invoice.item.remove')->addClass('btn btn-ghost btn-sm text-rose-600')
			->addOnCreateCallback(static fn(\Nette\Forms\Controls\SubmitButton $button) => $button->setValidationScope([]));
		$form->addSubmit('send', 'ui.common.save');

		$form->setDefaults($this->item !== null ? $this->defaults($this->item) : $this->newDefaults());
		$form->onSuccess[] = function (Form $form, array $values): void {
			try {
				$saved = $this->save->handle($this->tenant(), $this->item?->id, $this->toInput($values));
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				$this->redrawControl('form');
				return;
			} catch (DomainError $e) {
				$form->addError($this->errors->domain($e), false);
				$this->redrawControl('form');
				return;
			}
			$this->flash('ui.recurring.flash.saved');
			$this->redirect('detail', $saved->id);
		};
		return $form;
	}


	// ---------------------------------------------------------------- detail

	public function actionDetail(int $id): void
	{
		$this->item = $this->load($id);
	}


	public function renderDetail(int $id): void
	{
		$this->template->item = $this->item;
		$this->template->preview = $this->item !== null && !$this->item->finished ? $this->list->preview($this->tenant(), $id, ['count' => 6]) : [];
		$this->template->documents = $this->list->documents($this->tenant(), $id);
	}


	public function handleIssueNow(): void
	{
		try {
			$document = $this->issue->handle($this->tenant(), $this->id());
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash('ui.recurring.flash.issued', 'success', ['number' => $document->number ?? $this->translator->translate('ui.invoice.status.draft_lower')]);
		$this->redirect('this');
	}


	public function handleSkip(): void
	{
		$this->change(fn() => $this->schedule->skip($this->tenant(), $this->id()), 'ui.recurring.flash.skipped');
	}


	public function handlePause(): void
	{
		$this->change(fn() => $this->schedule->pause($this->tenant(), $this->id()), 'ui.recurring.flash.paused');
	}


	public function handleResume(): void
	{
		$this->change(fn() => $this->schedule->resume($this->tenant(), $this->id()), 'ui.recurring.flash.resumed');
	}


	public function handleDelete(): void
	{
		try {
			$this->save->delete($this->tenant(), $this->id());
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash('ui.recurring.flash.deleted');
		$this->redirect('default');
	}


	// ---------------------------------------------------------------- pomocné

	private function change(callable $action, string $flash): void
	{
		try {
			$action();
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash($flash);
		$this->redirect('this');
	}


	private function id(): int
	{
		return $this->item !== null ? $this->item->id : (int) $this->getParameter('id');
	}


	private function load(int $id): RecurringDocumentDto
	{
		try {
			return $this->list->get($this->tenant(), $id);
		} catch (DomainError $e) {
			$this->failWith($e, 'default');
		}
	}


	/** @return array<string, mixed> nová šablona, případně předvyplněná z dokladu (?from=<id>&kind=proforma|invoice) */
	private function newDefaults(): array
	{
		$today = $this->clock->today()->modify('first day of next month');
		$defaults = ['startsOn' => $today->format('Y-m-d'), 'outputType' => 'proforma', 'issueMode' => 'issue', 'items' => [['quantity' => '1']]];
		$from = $this->getParameter('from');
		if ($from === null) {
			return $defaults;
		}
		$kind = IssuedDocumentKind::tryFrom((string) $this->getParameter('kind')) ?? IssuedDocumentKind::Invoice;
		try {
			$doc = $this->getInvoice->handle($this->tenant(), (int) $from, $kind);
		} catch (DomainError) {
			return $defaults;
		}
		return [
			'name' => $doc->customer->name,
			'contactId' => $doc->contactId,
			'outputType' => $doc->type === 'proforma' ? 'proforma' : 'invoice',
			'startsOn' => $doc->periodTo !== null ? (new \DateTimeImmutable($doc->periodTo))->modify('+1 day')->format('Y-m-d') : $defaults['startsOn'],
			'currency' => $doc->currency,
			'paymentMethodId' => $doc->paymentMethodId,
			'bankAccountId' => $doc->bankAccountId,
			'categoryId' => $doc->categoryId,
			'noteBefore' => $doc->noteBefore,
			'noteFooter' => $doc->noteFooter,
			'issueMode' => 'issue',
			'vatMode' => $doc->vatMode === 'none' ? '' : $doc->vatMode,
			'items' => array_map(static fn($i) => ['name' => $i->name, 'quantity' => str_replace('.', ',', $i->quantity), 'unit' => $i->unit, 'unitPrice' => str_replace('.', ',', $i->unitPrice), 'vatRate' => $i->vatRate === null ? '' : (string) (int) (float) $i->vatRate], $doc->items),
		];
	}


	/** @return array<string, mixed> */
	private function defaults(RecurringDocumentDto $t): array
	{
		return [
			'name' => $t->name,
			'contactId' => $t->contactId,
			'outputType' => $t->outputType,
			'seriesId' => $t->numberSeriesId,
			'intervalCount' => $t->intervalUnit === 'year' ? $t->intervalCount * 12 : $t->intervalCount,
			'startsOn' => $t->startsOn,
			'endsOn' => $t->endsOn,
			'maxOccurrences' => $t->maxOccurrences,
			'billInArrears' => $t->billInArrears ? 1 : 0,
			'issueOffsetDays' => $t->issueOffsetDays,
			'issueMode' => $t->issueMode,
			'dueDays' => $t->dueDays,
			'currency' => $t->currency,
			'paymentMethodId' => $t->paymentMethodId,
			'bankAccountId' => $t->bankAccountId,
			'categoryId' => $t->categoryId,
			'noteBefore' => $t->noteBefore,
			'noteFooter' => $t->noteFooter,
			'vatMode' => $t->vatMode ?? '',
			'items' => array_map(static fn($i) => ['name' => $i->name, 'quantity' => str_replace('.', ',', $i->quantity), 'unit' => $i->unit, 'unitPrice' => str_replace('.', ',', $i->unitPrice), 'vatRate' => $i->vatRate ?? ''], $t->items),
		];
	}


	/**
	 * @param array<string, mixed> $values
	 * @return array<string, mixed>
	 */
	private function toInput(array $values): array
	{
		$date = static fn(mixed $d): ?string => $d instanceof \DateTimeInterface ? $d->format('Y-m-d') : null;
		$months = (int) $values['intervalCount'];
		$items = [];
		foreach ((array) $values['items'] as $item) {
			$items[] = [
				'name' => $item['name'],
				'quantity' => InvoicePresenter::decimal((string) $item['quantity']),
				'unit' => $item['unit'],
				'unitPrice' => InvoicePresenter::decimal((string) $item['unitPrice']),
				'vatRate' => ($item['vatRate'] ?? '') !== '' ? (string) $item['vatRate'] : null,
			];
		}
		return [
			'name' => $values['name'],
			'contactId' => $values['contactId'],
			'outputType' => $values['outputType'],
			'seriesId' => $values['seriesId'],
			'intervalUnit' => $months % 12 === 0 ? 'year' : 'month',
			'intervalCount' => $months % 12 === 0 ? intdiv($months, 12) : $months,
			'startsOn' => $date($values['startsOn']),
			'endsOn' => $date($values['endsOn']),
			'maxOccurrences' => $values['maxOccurrences'],
			'billInArrears' => (bool) $values['billInArrears'],
			'issueOffsetDays' => (int) $values['issueOffsetDays'],
			'issueMode' => $values['issueMode'],
			'dueDays' => $values['dueDays'],
			'currency' => $values['currency'],
			'paymentMethodId' => $values['paymentMethodId'],
			'bankAccountId' => $values['bankAccountId'],
			'categoryId' => $values['categoryId'],
			'noteBefore' => $values['noteBefore'],
			'noteFooter' => $values['noteFooter'],
			'items' => $items,
			'vatMode' => ($values['vatMode'] ?? '') !== '' ? $values['vatMode'] : null,
		];
	}


	/** firma má (nebo měla) registraci k DPH – formulář ukáže režim a sazby */
	private function hasVat(): bool
	{
		return $this->vatRegistrations->handle($this->tenant())->registrations !== [];
	}
}
