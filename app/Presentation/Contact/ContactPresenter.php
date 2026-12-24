<?php

declare(strict_types=1);

namespace App\Presentation\Contact;

use App\Application\Contact\ContactDto;
use App\Application\Contact\DeactivateContactHandler;
use App\Application\Contact\ListContactsQuery;
use App\Application\Contact\SaveContactHandler;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\DomainError;
use App\Presentation\UI\FormFactory;
use App\Presentation\UI\SecuredPresenter;
use Nette\Application\Attributes\Persistent;
use Nette\Application\UI\Form;


/** Kontakty (odběratelé) – sdílené všemi firmami účtu. */
final class ContactPresenter extends SecuredPresenter
{
	#[Persistent]
	public ?string $q = null;

	#[Persistent]
	public bool $inactive = false;

	#[Persistent]
	public int $page = 1;

	private ?ContactDto $contact = null;


	public function __construct(
		private readonly ListContactsQuery $contacts,
		private readonly SaveContactHandler $save,
		private readonly DeactivateContactHandler $deactivate,
		private readonly FormFactory $forms,
		private readonly \App\Application\Contact\CheckContactVatHandler $checkVat,
	) {
		parent::__construct();
	}


	public function renderDefault(): void
	{
		$this->template->result = $this->contacts->handle($this->tenant(), [
			'query' => $this->q,
			'active' => $this->inactive ? null : true,
			'page' => max(1, $this->page),
			'limit' => 25,
		]);
		$this->redrawControl('list');
	}


	public function actionEdit(?int $id = null): void
	{
		if ($id !== null) {
			try {
				$this->contact = $this->contacts->get($this->tenant(), $id);
			} catch (DomainError $e) {
				$this->failWith($e, 'default');
			}
		}
		$this->template->contact = $this->contact;
	}


	protected function createComponentSearchForm(): Form
	{
		$form = $this->createForm(protect: false);
		$form->setMethod('GET');
		$form->addText('q', 'ui.contact.search')->setDefaultValue($this->q)
			->setHtmlAttribute('placeholder', $this->translator->translate('ui.contact.search_placeholder'))
			->setHtmlAttribute('data-shortcut', 'search');
		$form->addCheckbox('inactive', 'ui.contact.show_inactive')->setDefaultValue($this->inactive);
		$form->addSubmit('search', 'ui.common.search');
		$form->onSuccess[] = function (Form $form, array $values): void {
			$this->q = trim((string) $values['q']) ?: null;
			$this->inactive = (bool) $values['inactive'];
			$this->page = 1;
			$this->isAjax() ? $this->redrawControl('list') : $this->redirect('this');
		};
		return $form;
	}


	protected function createComponentContactForm(): Form
	{
		$form = $this->createForm();
		$this->forms->addContactFields($form);
		$form->addTextArea('billingEmails', 'ui.contact.billing_emails', null, 2)->setOption('description', 'ui.contact.billing_emails_hint')
			->setHtmlAttribute('data-testid', 'billing-emails');
		$form->addInteger('defaultDueDays', 'ui.contact.default_due_days')
			->setOption('description', 'ui.contact.default_due_days_hint')->setOption('col', 'third')
			->addCondition(Form::Filled)->addRule(Form::Range, 'validation.range', [0, 365]);
		$form->addTextArea('bankAccounts', 'ui.contact.bank_accounts', null, 2)->setOption('description', 'ui.contact.bank_accounts_hint')
			->setHtmlAttribute('data-testid', 'contact-bank-accounts');
		$form->addSelect('vatPayer', 'ui.contact.vat_payer', ['' => 'ui.contact.vat_payer_unknown', '1' => 'ui.common.yes', '0' => 'ui.common.no'])
			->setOption('col', 'third')->setOption('description', 'ui.contact.vat_payer_hint');
		$form->addTextArea('note', 'ui.contact.note', null, 3);
		$form->addSubmit('send', 'ui.common.save');
		if ($this->contact !== null) {
			$form->setDefaults([
				'vatPayer' => $this->contact->vatPayer === null ? '' : ($this->contact->vatPayer ? '1' : '0'),
				'billingEmails' => implode("\n", $this->contact->billingEmails),
				'bankAccounts' => implode("\n", array_map(static fn($a) => $a->formatted, $this->contact->bankAccounts)),
			] + $this->contact->toArray());
		}
		$form->onSuccess[] = function (Form $form, array $values): void {
			$values['billingEmails'] = array_values(array_filter(array_map('trim', preg_split('~[,;\s]+~', (string) $values['billingEmails']) ?: [])));
			$values['bankAccounts'] = self::parseBankAccounts((string) $values['bankAccounts']);
			$values['vatPayer'] = $values['vatPayer'] === '' || $values['vatPayer'] === null ? null : (bool) $values['vatPayer'];
			try {
				$contact = $this->save->handle($this->tenant(), $this->contact?->id, $values);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				return;
			}
			$this->flash($this->contact === null ? 'ui.contact.flash.created' : 'ui.contact.flash.saved');
			$this->redirect('default');
		};
		return $form;
	}


	/**
	 * řádky „předčíslí-číslo/kód“ nebo IBAN → vstup služby; první řádek = výchozí účet
	 * @return list<array<string, mixed>>
	 */
	private static function parseBankAccounts(string $text): array
	{
		$accounts = [];
		foreach (preg_split('~\R~', $text) ?: [] as $line) {
			$line = trim($line);
			if ($line === '') {
				continue;
			}
			$compact = strtoupper(str_replace(' ', '', $line));
			$accounts[] = preg_match('~^([\d-]+)/(\d{4})$~D', $compact, $m)
				? ['accountNumber' => $m[1], 'bankCode' => $m[2], 'isDefault' => $accounts === []]
				: ['iban' => $compact, 'isDefault' => $accounts === []];
		}
		return $accounts;
	}


	/** „Ověřit v registru plátců DPH“ */
	public function handleCheckVat(int $id): void
	{
		try {
			$contact = $this->checkVat->handle($this->tenant(), $id);
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash($contact->vatUnreliable ? 'ui.contact.vat_unreliable_found' : ($contact->vatPayer ? 'ui.contact.vat_checked_payer' : 'ui.contact.vat_checked_not_payer'),
			$contact->vatUnreliable ? 'warning' : 'success');
		$this->redirect('this');
	}


	public function handleToggleActive(int $id, bool $active): void
	{
		try {
			$this->deactivate->handle($this->tenant(), $id, $active);
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash($active ? 'ui.contact.flash.activated' : 'ui.contact.flash.deactivated');
		$this->redirect('this');
	}
}
