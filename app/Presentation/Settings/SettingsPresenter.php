<?php

declare(strict_types=1);

namespace App\Presentation\Settings;

use App\Application\Bank\GetBankTransactionQuery;
use App\Application\Bank\PaymentRuleDto;
use App\Application\Bank\PaymentRulesHandler;
use App\Application\Bank\SaveBankSettingsHandler;
use App\Application\Invoice\SaveProformaSettingsHandler;
use App\Application\Company\BankAccountDto;
use App\Application\Company\DeleteUnitHandler;
use App\Application\Company\CompanyLogoHandler;
use App\Application\Company\GetCompanySettingsQuery;
use App\Application\Company\ListBankAccountsQuery;
use App\Application\Company\ListPaymentMethodsQuery;
use App\Application\Company\ListUnitsQuery;
use App\Application\Company\PaymentMethodDto;
use App\Application\Company\SaveBankAccountHandler;
use App\Application\Company\SavePaymentMethodHandler;
use App\Application\Company\SaveUnitHandler;
use App\Application\Company\UnitDto;
use App\Application\Company\UpdateCompanySettingsHandler;
use App\Application\Finance\CategoryDto;
use App\Application\Finance\DeleteCategoryHandler;
use App\Application\Finance\ListCategoriesQuery;
use App\Application\Finance\SaveCategoryHandler;
use App\Application\Finance\SaveCategoryDefaultsHandler;
use App\Application\Mail\GetMailSettingsQuery;
use App\Application\Mail\ListMailTemplatesQuery;
use App\Application\Mail\MailTemplateDto;
use App\Application\Mail\MailTemplateRenderer;
use App\Application\Mail\PreviewMailTemplateQuery;
use App\Application\Mail\ResetMailTemplateHandler;
use App\Application\Mail\MailSendFailed;
use App\Application\Mail\SendMailTemplatePreviewHandler;
use App\Application\Mail\SendTestEmailHandler;
use App\Application\Mail\UpdateMailSettingsHandler;
use App\Application\Mail\UpdateMailTemplateHandler;
use App\Application\NumberSeries\DeleteNumberSeriesHandler;
use App\Application\NumberSeries\ListNumberSeriesQuery;
use App\Application\NumberSeries\NumberSeriesDto;
use App\Application\NumberSeries\SaveNumberSeriesHandler;
use App\Application\NumberSeries\SetLastNumberHandler;
use App\Application\Shared\ValidationFailed;
use App\Application\Upload\UploadFormats;
use App\Application\Vat\DeleteVatRegistrationHandler;
use App\Application\Vat\EndVatRegistrationHandler;
use App\Application\Vat\ListVatRegistrationsQuery;
use App\Application\Vat\SaveVatRegistrationHandler;
use App\Application\Vat\VatRegistrationDto;
use App\Application\Vat\VatRegistrationsDto;
use App\Model\Shared\DomainError;
use App\Application\Currency\Currencies;
use App\Presentation\UI\CategoryOptions;
use App\Presentation\UI\FormFactory;
use App\Presentation\UI\SecuredPresenter;
use App\Presentation\UI\UploadField;
use Nette\Application\Responses\CallbackResponse;
use Nette\Application\UI\Form;
use Nette\Http\FileUpload;
use Nette\Http\IRequest;
use Nette\Http\IResponse;


/** Nastavení aktivní firmy: údaje, bankovní účty, jednotky, způsoby úhrady, kategorie, číselné řady, e-maily (SMTP, šablony). */
final class SettingsPresenter extends SecuredPresenter
{
	private ?BankAccountDto $bankAccount = null;
	private ?UnitDto $unit = null;
	private ?PaymentMethodDto $paymentMethod = null;
	private ?CategoryDto $category = null;
	private ?PaymentRuleDto $rule = null;

	/** @var array<string, mixed> předvyplnění nového pravidla (šablona / pohyb) */
	private array $ruleDefaults = [];
	private ?NumberSeriesDto $series = null;
	private ?MailTemplateDto $mailTemplate = null;
	private ?VatRegistrationDto $vatRegistration = null;


	public function __construct(
		private readonly GetCompanySettingsQuery $getCompany,
		private readonly UpdateCompanySettingsHandler $updateCompany,
		private readonly CompanyLogoHandler $companyLogo,
		private readonly ListBankAccountsQuery $bankAccounts,
		private readonly SaveBankAccountHandler $saveBankAccount,
		private readonly ListUnitsQuery $units,
		private readonly SaveUnitHandler $saveUnit,
		private readonly DeleteUnitHandler $deleteUnit,
		private readonly ListPaymentMethodsQuery $paymentMethods,
		private readonly SavePaymentMethodHandler $savePaymentMethod,
		private readonly ListCategoriesQuery $categories,
		private readonly SaveCategoryHandler $saveCategory,
		private readonly DeleteCategoryHandler $deleteCategory,
		private readonly SaveCategoryDefaultsHandler $saveCategoryDefaults,
		private readonly SaveBankSettingsHandler $saveBankSettings,
		private readonly SaveProformaSettingsHandler $saveProformaSettings,
		private readonly PaymentRulesHandler $rules,
		private readonly GetBankTransactionQuery $bankTransaction,
		private readonly ListNumberSeriesQuery $numberSeries,
		private readonly SaveNumberSeriesHandler $saveSeries,
		private readonly SetLastNumberHandler $setLastNumber,
		private readonly DeleteNumberSeriesHandler $deleteSeries,
		private readonly GetMailSettingsQuery $getMailSettings,
		private readonly UpdateMailSettingsHandler $updateMailSettings,
		private readonly SendTestEmailHandler $testEmail,
		private readonly ListMailTemplatesQuery $mailTemplates,
		private readonly UpdateMailTemplateHandler $updateMailTemplate,
		private readonly ResetMailTemplateHandler $resetMailTemplate,
		private readonly PreviewMailTemplateQuery $previewMailTemplate,
		private readonly SendMailTemplatePreviewHandler $sendPreview,
		private readonly ListVatRegistrationsQuery $vatRegistrations,
		private readonly SaveVatRegistrationHandler $saveVatRegistration,
		private readonly EndVatRegistrationHandler $endVatRegistration,
		private readonly DeleteVatRegistrationHandler $deleteVatRegistration,
		private readonly FormFactory $forms,
		private readonly UploadFormats $uploadFormats,
	) {
		parent::__construct();
	}


	// ---------------------------------------------------------------- firma

	protected function createComponentCompanyForm(): Form
	{
		$form = $this->createForm();
		$this->forms->addCompanyFields($form);
		$form->addSubmit('send', 'ui.common.save');
		$company = $this->getCompany->handle($this->tenant());
		$form->setDefaults($company->toArray());
		$form->onSuccess[] = function (Form $form, array $values): void {
			try {
				$this->updateCompany->handle($this->tenant(), $values);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				return;
			}
			$this->flash('ui.settings.flash.saved');
			$this->redirect('this');
		};
		return $form;
	}


	public function renderCompany(): void
	{
		$this->template->vat = $this->vatRegistrations->handle($this->tenant());
		$this->template->hasLogo = $this->getCompany->handle($this->tenant())->hasLogo;
	}


	/** logo do hlavičky PDF: nahrání nahradí dosavadní (vystavené doklady si nechají své) */
	protected function createComponentLogoForm(): Form
	{
		$form = $this->createForm();
		$upload = $form->addUpload('file', 'ui.settings.logo.file')->setRequired('validation.required');
		UploadField::configure($upload, $this->uploadFormats->logo(), $this->translator, 'ui.settings.logo.hint', 'ui.settings.logo.converted');
		$form->addSubmit('send', 'ui.settings.logo.upload');
		$form->onSuccess[] = function (Form $form, array $values) use ($upload): void {
			$file = $values['file'];
			if (!$file instanceof FileUpload || !$file->isOk()) {
				$upload->addError($this->translator->translate('errors.company.logo_empty'));
				return;
			}
			try {
				$this->companyLogo->uploadContent($this->tenant(), $file->getUntrustedName(), (string) $file->getContents());
			} catch (DomainError $e) {
				$upload->addError($this->errors->domain($e));
				return;
			}
			$this->flash('ui.settings.logo.flash.uploaded');
			$this->redirect('this');
		};
		return $form;
	}


	/** velikost loga na konceptech a nově vystavených dokladech */
	protected function createComponentLogoSizeForm(): Form
	{
		$form = $this->createForm();
		$form->addSelect('size', 'ui.settings.logo.size', [
			'small' => 'ui.settings.logo.sizes.small',
			'medium' => 'ui.settings.logo.sizes.medium',
			'large' => 'ui.settings.logo.sizes.large',
		])->setDefaultValue($this->getCompany->handle($this->tenant())->logoSize)->setOption('col', 'half');
		$form->addSubmit('send', 'ui.settings.logo.size_save');
		$form->onSuccess[] = function (Form $form, array $values): void {
			$this->companyLogo->resize($this->tenant(), $values);
			$this->flash('ui.settings.logo.flash.resized');
			$this->redirect('this');
		};
		return $form;
	}


	public function handleRemoveLogo(): void
	{
		$this->companyLogo->remove($this->tenant());
		$this->flash('ui.settings.logo.flash.removed');
		$this->redirect('this');
	}


	/** náhled loga (obrázek inline) */
	public function actionLogo(): void
	{
		try {
			$file = $this->companyLogo->download($this->tenant());
		} catch (DomainError $e) {
			$this->failWith($e, 'company');
		}
		$this->sendResponse(new CallbackResponse(static function (IRequest $request, IResponse $response) use ($file): void {
			$response->setContentType($file->mimeType);
			$response->setHeader('Content-Disposition', 'inline; filename="' . addcslashes($file->filename, '"\\') . '"');
			$response->setHeader('Content-Length', (string) strlen($file->content));
			$response->setHeader('Cache-Control', 'private, no-store');
			$response->setHeader('X-Content-Type-Options', 'nosniff');
			echo $file->content;
		}));
	}


	// ---------------------------------------------------------------- registrace k DPH (Firma → DPH)

	public function actionVatRegistration(?int $id = null, bool $end = false): void
	{
		$vat = $this->vatRegistrations->handle($this->tenant());
		if ($id !== null) {
			$this->vatRegistration = $this->findById($vat->registrations, $id);
		} elseif ($end) {
			$this->error();
		}
		$this->template->item = $this->vatRegistration;
		$this->template->end = $end;
		$this->template->vat = $vat;
	}


	protected function createComponentVatRegistrationForm(): Form
	{
		$form = $this->createForm();
		$status = $form->addSelect('status', 'ui.vat.form.status', [
			'payer' => 'ui.vat.status.payer',
			'identified' => 'ui.vat.status.identified',
		])->setOption('col', 'half');
		$form->addText('dic', 'ui.vat.form.dic')->setRequired('validation.required')->setMaxLength(16)->setOption('col', 'half')
			->setOption('description', 'ui.vat.form.dic_hint')
			->addRule(Form::Pattern, 'errors.vat_registration.dic_invalid', '\s*CZ\s*\d{8,10}\s*');
		$form->addDate('validFrom', 'ui.vat.form.valid_from')->setRequired('validation.required')->setOption('col', 'half')
			->setOption('description', 'ui.vat.form.valid_from_hint');
		$form->addDate('validTo', 'ui.vat.form.valid_to')->setOption('col', 'half')->setOption('description', 'ui.vat.form.valid_to_hint');
		$form->addSelect('taxPeriod', 'ui.vat.form.tax_period', [
			'month' => 'ui.vat.tax_period.month',
			'quarter' => 'ui.vat.tax_period.quarter',
		])->setOption('col', 'half')->setOption('description', 'ui.vat.form.tax_period_hint')
			->addConditionOn($status, Form::Equal, 'payer')->setRequired('validation.required');
		$form->addTextArea('note', 'ui.vat.form.note', null, 2)->setOption('description', 'ui.vat.form.note_hint');
		$form->addSubmit('send', 'ui.common.save');
		$company = $this->getCompany->handle($this->tenant());
		$form->setDefaults($this->vatRegistration !== null ? $this->vatRegistration->toArray() : ['dic' => $company->dic, 'taxPeriod' => 'month']);
		$form->onSuccess[] = function (Form $form, array $values): void {
			$input = self::vatInput($values);
			try {
				$result = $this->saveVatRegistration->handle($this->tenant(), $this->vatRegistration?->id, $input);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				return;
			} catch (DomainError $e) {
				$form->addError($this->errors->domain($e), false);
				return;
			}
			$this->vatFlash($result, $input['dic']);
			$this->redirect('company#vat');
		};
		return $form;
	}


	protected function createComponentVatEndForm(): Form
	{
		$form = $this->createForm();
		$form->addDate('validTo', 'ui.vat.end.valid_to')->setOption('description', 'ui.vat.end.valid_to_hint');
		$form->addSubmit('send', 'ui.vat.end.submit');
		if ($this->vatRegistration !== null) {
			$form->setDefaults(['validTo' => $this->vatRegistration->validTo]);
		}
		$form->onSuccess[] = function (Form $form, array $values): void {
			\assert($this->vatRegistration !== null);
			try {
				$this->endVatRegistration->handle($this->tenant(), $this->vatRegistration->id, self::vatInput($values));
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				return;
			} catch (DomainError $e) {
				$form->addError($this->errors->domain($e), false);
				return;
			}
			$this->flash('ui.vat.flash.ended');
			$this->redirect('company#vat');
		};
		return $form;
	}


	public function handleDeleteVatRegistration(int $id): void
	{
		try {
			$this->deleteVatRegistration->handle($this->tenant(), $id);
		} catch (ValidationFailed $e) {
			$this->flashMessage($this->errors->fieldMessage($e->errors[0]), 'error');
			$this->redirect('company#vat');
		} catch (DomainError $e) {
			$this->failWith($e, 'company');
		}
		$this->flash('ui.settings.flash.deleted');
		$this->redirect('company#vat');
	}


	/**
	 * @param array<string, mixed> $values
	 * @return array<string, mixed>
	 */
	private static function vatInput(array $values): array
	{
		foreach (['validFrom', 'validTo'] as $field) {
			if (array_key_exists($field, $values)) {
				$values[$field] = $values[$field] instanceof \DateTimeInterface ? $values[$field]->format('Y-m-d') : null;
			}
		}
		if (isset($values['dic'])) {
			$values['dic'] = strtoupper(preg_replace('~\s+~', '', (string) $values['dic']) ?? '');
		}
		if (($values['status'] ?? null) === 'identified') {
			$values['taxPeriod'] = null;
		}
		return $values;
	}


	/** uloženo + výsledek ověření DIČ v Registru plátců DPH (jen informace) */
	private function vatFlash(VatRegistrationsDto $result, string $dic): void
	{
		$this->flash('ui.settings.flash.saved');
		if ($result->registryCheck !== null) {
			$this->flash('ui.vat.registry.' . $result->registryCheck, $result->registryCheck === 'confirmed' ? 'success' : 'warning', ['dic' => $dic]);
		}
	}


	// ---------------------------------------------------------------- bankovní účty

	public function renderBankAccounts(): void
	{
		$this->template->items = $this->bankAccounts->handle($this->tenant());
	}


	/** výzvy k úhradě: automatická faktura po úplné úhradě (stránka číselných řad) */
	protected function createComponentProformaSettingsForm(): Form
	{
		$form = $this->createForm();
		$form->addCheckbox('autoInvoice', 'ui.proforma.settings.auto_invoice')
			->setOption('description', 'ui.proforma.settings.auto_invoice_hint');
		$form->addCheckbox('autoSendInvoice', 'ui.proforma.settings.auto_send_invoice')
			->setOption('description', 'ui.proforma.settings.auto_send_invoice_hint');
		$form->addSubmit('send', 'ui.common.save');
		$company = $this->getCompany->handle($this->tenant());
		$form->setDefaults(['autoInvoice' => $company->proformaAutoInvoice, 'autoSendInvoice' => $company->proformaAutoSendInvoice]);
		$form->onSuccess[] = function (Form $form, array $values): void {
			$this->saveCatalog($form, fn() => $this->saveProformaSettings->handle($this->tenant(), $values), 'numberSeries');
		};
		return $form;
	}


	/** nastavení párování plateb (karta bez VS) */
	protected function createComponentBankSettingsForm(): Form
	{
		$form = $this->createForm();
		$form->addCheckbox('cardAutoMatch', 'ui.bank_account.card_auto_match')
			->setOption('description', 'ui.bank_account.card_auto_match_hint');
		$form->addSubmit('send', 'ui.common.save');
		$form->setDefaults(['cardAutoMatch' => $this->getCompany->handle($this->tenant())->bankCardAutoMatch]);
		$form->onSuccess[] = function (Form $form, array $values): void {
			$this->saveCatalog($form, fn() => $this->saveBankSettings->handle($this->tenant(), $values), 'bankAccounts');
		};
		return $form;
	}


	public function actionBankAccount(?int $id = null): void
	{
		if ($id !== null) {
			$this->bankAccount = $this->findById($this->bankAccounts->handle($this->tenant()), $id);
		}
		$this->template->item = $this->bankAccount;
	}


	protected function createComponentBankAccountForm(): Form
	{
		$form = $this->createForm();
		$form->addText('name', 'ui.bank_account.name')->setRequired('validation.required')->setMaxLength(255);
		$type = $form->addSelect('type', 'ui.bank_account.type', [
			'bank' => 'ui.bank_account.types.bank',
			'cash' => 'ui.bank_account.types.cash',
		])->setDefaultValue('bank')->setOption('col', 'third')->setOption('description', 'ui.bank_account.type_hint');
		$form->addText('accountNumber', 'ui.bank_account.account_number')->setMaxLength(20)
			->setOption('col', 'half')->setOption('description', 'ui.bank_account.account_number_hint')
			->addConditionOn($type, Form::Equal, 'bank')->setRequired('validation.required');
		$form->addText('bankCode', 'ui.bank_account.bank_code')->setMaxLength(4)->setOption('col', 'third')
			->addConditionOn($type, Form::Equal, 'bank')->setRequired('validation.required');
		$form->addText('iban', 'ui.bank_account.iban')->setMaxLength(34)->setOption('col', 'half')
			->setOption('description', 'ui.bank_account.iban_hint');
		$form->addText('bic', 'ui.bank_account.bic')->setMaxLength(11)->setOption('col', 'third');
		$form->addSelect('currency', 'ui.bank_account.currency', array_combine(Currencies::Supported, Currencies::Supported))
			->setTranslator(null)->setDefaultValue('CZK')->setOption('col', 'third')->setOption('description', 'ui.bank_account.currency_hint');
		$form->addCheckbox('isDefault', 'ui.bank_account.is_default')->setOption('col', 'half');
		$form->addCheckbox('active', 'ui.common.active')->setDefaultValue(true)->setOption('col', 'half');
		$form->addCheckbox('pairingEnabled', 'ui.bank_account.pairing_enabled')->setOption('col', 'full')
			->setOption('description', 'ui.bank_account.pairing_enabled_hint');
		$form->addSubmit('send', 'ui.common.save');
		if ($this->bankAccount !== null) {
			$form->setDefaults($this->bankAccount->toArray());
		}
		$form->onSuccess[] = function (Form $form, array $values): void {
			$values['iban'] = $values['iban'] === '' ? null : strtoupper(str_replace(' ', '', (string) $values['iban']));
			$this->saveCatalog($form, fn() => $this->saveBankAccount->handle($this->tenant(), $this->bankAccount?->id, $values), 'bankAccounts');
		};
		return $form;
	}


	// ---------------------------------------------------------------- jednotky

	public function renderUnits(): void
	{
		$this->template->items = $this->units->handle($this->tenant());
	}


	public function actionUnit(?int $id = null): void
	{
		if ($id !== null) {
			$this->unit = $this->findById($this->units->handle($this->tenant()), $id);
		}
		$this->template->item = $this->unit;
	}


	protected function createComponentUnitForm(): Form
	{
		$form = $this->createForm();
		$form->addText('code', 'ui.unit.code')->setRequired('validation.required')->setMaxLength(10)->setOption('col', 'third')
			->setOption('description', 'ui.unit.code_hint');
		$form->addText('label', 'ui.unit.label')->setRequired('validation.required')->setMaxLength(50)->setOption('col', 'third');
		$form->addInteger('sortOrder', 'ui.common.sort_order')->setDefaultValue(0)->setOption('col', 'third');
		$form->addCheckbox('active', 'ui.common.active')->setDefaultValue(true);
		$form->addSubmit('send', 'ui.common.save');
		if ($this->unit !== null) {
			$form->setDefaults($this->unit->toArray());
		}
		$form->onSuccess[] = function (Form $form, array $values): void {
			$this->saveCatalog($form, fn() => $this->saveUnit->handle($this->tenant(), $this->unit?->id, $values), 'units');
		};
		return $form;
	}


	public function handleDeleteUnit(int $id): void
	{
		try {
			$this->deleteUnit->handle($this->tenant(), $id);
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash('ui.settings.flash.deleted');
		$this->redirect('units');
	}


	// ---------------------------------------------------------------- způsoby úhrady

	public function renderPaymentMethods(): void
	{
		$this->template->items = $this->paymentMethods->handle($this->tenant());
	}


	public function actionPaymentMethod(?int $id = null): void
	{
		if ($id !== null) {
			$this->paymentMethod = $this->findById($this->paymentMethods->handle($this->tenant()), $id);
		}
		$this->template->item = $this->paymentMethod;
	}


	protected function createComponentPaymentMethodForm(): Form
	{
		$form = $this->createForm();
		$form->addSelect('code', 'ui.payment_method.code', [
			'transfer' => 'ui.payment_method.codes.transfer',
			'cash' => 'ui.payment_method.codes.cash',
			'card' => 'ui.payment_method.codes.card',
			'other' => 'ui.payment_method.codes.other',
		])->setOption('col', 'half');
		$form->addText('label', 'ui.payment_method.label')->setRequired('validation.required')->setMaxLength(100)->setOption('col', 'half');
		$form->addSelect('rounding', 'ui.payment_method.rounding', [
			'none' => 'ui.payment_method.roundings.none',
			'whole_currency' => 'ui.payment_method.roundings.whole_currency',
		])->setOption('col', 'half');
		$form->addCheckbox('showBankDetails', 'ui.payment_method.show_bank_details')->setOption('col', 'half');
		$form->addCheckbox('showQr', 'ui.payment_method.show_qr')->setOption('col', 'half');
		$form->addCheckbox('isDefault', 'ui.payment_method.is_default')->setOption('col', 'half');
		$form->addCheckbox('active', 'ui.common.active')->setDefaultValue(true);
		$form->addSubmit('send', 'ui.common.save');
		if ($this->paymentMethod !== null) {
			$form->setDefaults($this->paymentMethod->toArray());
		}
		$form->onSuccess[] = function (Form $form, array $values): void {
			$this->saveCatalog($form, fn() => $this->savePaymentMethod->handle($this->tenant(), $this->paymentMethod?->id, $values), 'paymentMethods');
		};
		return $form;
	}


	// ---------------------------------------------------------------- kategorie příjmů a výdajů

	public function renderCategories(): void
	{
		$this->template->items = $this->categories->handle($this->tenant());
	}


	/** výchozí kategorie vydaných faktur a účtenek / přijatých dokladů */
	protected function createComponentCategoryDefaultsForm(): Form
	{
		$company = $this->getCompany->handle($this->tenant());
		$keep = [$company->defaultIncomeCategoryId, $company->defaultExpenseCategoryId];
		$form = $this->createForm();
		$form->addSelect('defaultIncomeCategoryId', 'ui.category.default_income', CategoryOptions::build($this->categories->handle($this->tenant(), ['direction' => 'income']), $keep))
			->setTranslator(null)->setPrompt($this->translator->translate('ui.category.none'))->checkDefaultValue(false)->setOption('col', 'half');
		$form->addSelect('defaultExpenseCategoryId', 'ui.category.default_expense', CategoryOptions::build($this->categories->handle($this->tenant(), ['direction' => 'expense']), $keep))
			->setTranslator(null)->setPrompt($this->translator->translate('ui.category.none'))->checkDefaultValue(false)->setOption('col', 'half');
		$form->addSubmit('send', 'ui.common.save');
		$form->setDefaults(['defaultIncomeCategoryId' => $company->defaultIncomeCategoryId, 'defaultExpenseCategoryId' => $company->defaultExpenseCategoryId]);
		$form->onSuccess[] = function (Form $form, array $values): void {
			$this->saveCatalog($form, fn() => $this->saveCategoryDefaults->handle($this->tenant(), $values), 'categories');
		};
		return $form;
	}


	public function actionCategory(?int $id = null, ?int $parentId = null, bool $group = false): void
	{
		if ($id !== null) {
			$this->category = $this->findById($this->categories->handle($this->tenant()), $id);
		}
		$this->template->item = $this->category;
		$this->template->isGroup = $this->category->isGroup ?? $group;
	}


	protected function createComponentCategoryForm(): Form
	{
		$isGroup = $this->category->isGroup ?? (bool) $this->getParameter('group');
		$form = $this->createForm();
		$form->addText('name', 'ui.category.name')->setRequired('validation.required')->setMaxLength(100)->setOption('col', 'half');
		if (!$isGroup) {
			$groups = [];
			foreach ($this->categories->handle($this->tenant()) as $item) {
				if ($item->isGroup) {
					$groups[$item->id] = $item->name;
				}
			}
			$form->addSelect('parentId', 'ui.category.parent', $groups)->setTranslator(null)
				->setPrompt($this->translator->translate('ui.category.no_parent'))->setOption('col', 'half')
				->setOption('description', 'ui.category.parent_hint');
		}
		$form->addSelect('direction', 'ui.category.direction', [
			'income' => 'ui.category.directions.income',
			'expense' => 'ui.category.directions.expense',
			'both' => 'ui.category.directions.both',
		])->setDefaultValue('expense')->setOption('col', 'half');
		$form->addSelect('taxTreatment', 'ui.category.tax_treatment', [
			'taxable' => 'ui.category.tax_treatments.taxable',
			'non_taxable' => 'ui.category.tax_treatments.non_taxable',
			'personal' => 'ui.category.tax_treatments.personal',
			'transfer' => 'ui.category.tax_treatments.transfer',
		])->setOption('col', 'half')->setOption('description', 'ui.category.tax_treatment_hint');
		$form->addText('color', 'ui.category.color')->setHtmlType('color')->setDefaultValue('#6366f1')->setOption('col', 'third');
		$form->addInteger('sortOrder', 'ui.common.sort_order')->setDefaultValue(0)->setOption('col', 'third');
		$form->addCheckbox('active', 'ui.common.active')->setDefaultValue(true);
		$form->addSubmit('send', 'ui.common.save');
		$parentId = $this->getParameter('parentId');
		if ($this->category !== null) {
			$form->setDefaults($this->category->toArray());
		} elseif ($parentId !== null && !$isGroup) {
			$form->setDefaults(['parentId' => (int) $parentId]);
		}
		$form->onSuccess[] = function (Form $form, array $values) use ($isGroup): void {
			$values['isGroup'] = $isGroup;
			$values['parentId'] = isset($values['parentId']) && $values['parentId'] !== '' ? (int) $values['parentId'] : null;
			$this->saveCatalog($form, fn() => $this->saveCategory->handle($this->tenant(), $this->category?->id, $values), 'categories');
		};
		return $form;
	}


	public function handleDeleteCategory(int $id): void
	{
		try {
			$this->deleteCategory->handle($this->tenant(), $id);
		} catch (DomainError $e) {
			$this->failWith($e, 'categories');
		}
		$this->flash('ui.settings.flash.deleted');
		$this->redirect('categories');
	}


	// ---------------------------------------------------------------- pravidla plateb

	/** šablony návrhů pravidel – kód kategorie a předvyplněné podmínky */
	private const array RuleTemplates = [
		'income_tax' => ['category' => 'income_tax', 'direction' => 'any', 'counterpartyAccount' => '721-*', 'counterpartyBankCode' => '0710'],
		'vat' => ['category' => 'vat_payment', 'direction' => 'any', 'counterpartyAccount' => '705-*', 'counterpartyBankCode' => '0710'],
		'social' => ['category' => 'insurance_social', 'direction' => 'any', 'counterpartyBankCode' => '0710'],
		'health' => ['category' => 'insurance_health', 'direction' => 'any'],
		'atm' => ['category' => 'personal_withdrawal', 'direction' => 'out', 'messageContains' => 'bankomat'],
	];


	public function renderRules(): void
	{
		$this->template->items = $items = $this->rules->list($this->tenant());
		$t = fn(string $key, array $params = []): string => (string) $this->translator->translate($key, $params);
		$summaries = [];
		foreach ($items as $r) {
			$parts = [$t('ui.rule.directions.' . $r->direction)];
			if ($r->counterpartyAccount !== null || $r->counterpartyBankCode !== null) {
				$parts[] = $t('ui.rule.counterparty_account') . ': ' . ($r->counterpartyAccount ?? '*') . ($r->counterpartyBankCode !== null ? '/' . $r->counterpartyBankCode : '');
			}
			foreach (['variableSymbol' => 'ui.invoice.variable_symbol', 'specificSymbol' => 'ui.invoice.specific_symbol', 'constantSymbol' => 'ui.invoice.constant_symbol'] as $field => $key) {
				if ($r->$field !== null) {
					$parts[] = $t($key) . ' ' . $r->$field;
				}
			}
			if ($r->messageContains !== null) {
				$parts[] = $t('ui.rule.message_contains') . ': ' . $r->messageContains;
			}
			if ($r->amountFrom !== null || $r->amountTo !== null) {
				$parts[] = $t('ui.rule.amount_range', ['from' => $r->amountFrom ?? '0', 'to' => $r->amountTo ?? '∞']);
			}
			$summaries[$r->id] = implode(' · ', $parts);
		}
		$this->template->summaries = $summaries;
		$this->template->templates = array_keys(self::RuleTemplates);
		$this->template->ownAccounts = array_values(array_filter($this->bankAccounts->handle($this->tenant(), onlyActive: true), static fn($a) => $a->type === 'bank'));
	}


	public function actionRule(?int $id = null, ?string $template = null, ?int $fromTransaction = null, ?int $ownAccount = null): void
	{
		if ($id !== null) {
			$this->rule = $this->findById($this->rules->list($this->tenant()), $id);
		} else {
			$this->ruleDefaults = $this->newRuleDefaults($template, $fromTransaction, $ownAccount);
		}
		$this->template->item = $this->rule;
	}


	/** @return array<string, mixed> */
	private function newRuleDefaults(?string $template, ?int $fromTransaction, ?int $ownAccount): array
	{
		$codes = [];
		foreach ($this->categories->handle($this->tenant()) as $c) {
			if ($c->code !== null) {
				$codes[$c->code] = $c->id;
			}
		}
		if ($fromTransaction !== null) {
			try {
				$t = $this->bankTransaction->handle($this->tenant(), $fromTransaction)->transaction;
			} catch (DomainError $e) {
				$this->failWith($e, 'rules');
			}
			return array_filter([
				'name' => $t->counterpartyName ?? $t->counterparty() ?? $t->message,
				'direction' => $t->isIncoming() ? 'in' : 'out',
				'counterpartyAccount' => $t->counterpartyAccount,
				'counterpartyBankCode' => $t->counterpartyBankCode,
				'variableSymbol' => $t->variableSymbol,
				'messageContains' => $t->counterpartyAccount === null ? $t->message : null,
				'categoryId' => $t->categoryId,
				'note' => $t->note,
			], static fn($v) => $v !== null && $v !== '');
		}
		if ($ownAccount !== null) {
			$account = $this->findById($this->bankAccounts->handle($this->tenant()), $ownAccount);
			return ['name' => $this->translator->translate('ui.rule.templates.transfer') . ' – ' . $account->name, 'direction' => 'any',
				'counterpartyAccount' => $account->accountNumber, 'counterpartyBankCode' => $account->bankCode, 'categoryId' => $codes['transfer'] ?? null];
		}
		if ($template !== null && isset(self::RuleTemplates[$template])) {
			$t = self::RuleTemplates[$template];
			return ['name' => $this->translator->translate('ui.rule.templates.' . $template), 'categoryId' => $codes[$t['category']] ?? null] + $t;
		}
		return [];
	}


	protected function createComponentRuleForm(): Form
	{
		$form = $this->createForm();
		$form->addText('name', 'ui.rule.name')->setRequired('validation.required')->setMaxLength(100)->setOption('col', 'half');
		$form->addSelect('categoryId', 'ui.rule.category', CategoryOptions::build($this->categories->handle($this->tenant()), [$this->rule?->categoryId]))
			->setTranslator(null)->setPrompt($this->translator->translate('ui.category.none'))->setRequired('validation.required')->setOption('col', 'half');
		$form->addSelect('direction', 'ui.rule.direction', ['any' => 'ui.rule.directions.any', 'in' => 'ui.rule.directions.in', 'out' => 'ui.rule.directions.out'])
			->setOption('col', 'third')->setOption('section', 'ui.rule.conditions');
		$accounts = [];
		foreach ($this->bankAccounts->handle($this->tenant()) as $account) {
			$accounts[$account->id] = $account->name;
		}
		$form->addSelect('bankAccountId', 'ui.rule.bank_account', $accounts)->setTranslator(null)
			->setPrompt($this->translator->translate('ui.rule.any_account'))->setOption('col', 'third');
		$form->addInteger('priority', 'ui.rule.priority')->setDefaultValue(0)->setOption('col', 'third')->setOption('description', 'ui.rule.priority_hint');
		$form->addText('counterpartyAccount', 'ui.rule.counterparty_account')->setMaxLength(40)->setOption('col', 'half')
			->setOption('description', 'ui.rule.counterparty_account_hint');
		$form->addText('counterpartyBankCode', 'ui.rule.counterparty_bank_code')->setMaxLength(4)->setOption('col', 'third');
		$form->addText('variableSymbol', 'ui.invoice.variable_symbol')->setMaxLength(10)->setOption('col', 'third');
		$form->addText('specificSymbol', 'ui.invoice.specific_symbol')->setMaxLength(10)->setOption('col', 'third');
		$form->addText('constantSymbol', 'ui.invoice.constant_symbol')->setMaxLength(10)->setOption('col', 'third');
		$form->addText('messageContains', 'ui.rule.message_contains')->setMaxLength(100)->setOption('col', 'half');
		$form->addText('amountFrom', 'ui.rule.amount_from')->setHtmlAttribute('inputmode', 'decimal')->setOption('col', 'third');
		$form->addText('amountTo', 'ui.rule.amount_to')->setHtmlAttribute('inputmode', 'decimal')->setOption('col', 'third');
		$form->addText('note', 'ui.rule.note')->setMaxLength(255)->setOption('section', 'ui.rule.action');
		$form->addCheckbox('active', 'ui.common.active')->setDefaultValue(true);
		$form->addSubmit('send', 'ui.common.save');
		$form->setDefaults($this->rule !== null ? $this->rule->toArray() : $this->ruleDefaults);
		$form->onSuccess[] = function (Form $form, array $values): void {
			foreach (['amountFrom', 'amountTo'] as $field) {
				$values[$field] = trim((string) $values[$field]) === '' ? null : str_replace([' ', ','], ['', '.'], (string) $values[$field]);
			}
			$this->saveCatalog($form, function () use ($values): void {
				$rule = $this->rules->save($this->tenant(), $this->rule?->id, $values);
				if ($rule->direction === 'any' && $rule->categoryDirection !== 'both') {
					$this->flash($rule->categoryDirection === 'income' ? 'ui.rule.flash.one_way_income' : 'ui.rule.flash.one_way_expense', 'warning', ['category' => $rule->categoryName]);
				}
			}, 'rules');
		};
		return $form;
	}


	public function handleDeleteRule(int $id): void
	{
		try {
			$this->rules->delete($this->tenant(), $id);
		} catch (DomainError $e) {
			$this->failWith($e, 'rules');
		}
		$this->flash('ui.settings.flash.deleted');
		$this->redirect('rules');
	}


	public function handleApplyRules(): void
	{
		$result = $this->rules->apply($this->tenant());
		$this->flash('ui.rule.flash.applied', 'success', ['categorized' => $result->matchedCount, 'checked' => $result->checkedCount]);
		$this->flashSkippedRules($result->skippedCount, $result->skippedRules);
		$this->redirect('rules');
	}


	// ---------------------------------------------------------------- číselné řady

	public function renderNumberSeries(): void
	{
		$this->template->items = $this->numberSeries->handle($this->tenant());
	}


	public function actionSeries(?int $id = null): void
	{
		if ($id !== null) {
			try {
				$this->series = $this->numberSeries->get($this->tenant(), $id);
			} catch (DomainError $e) {
				$this->failWith($e, 'numberSeries');
			}
		}
		$this->template->item = $this->series;
	}


	protected function createComponentSeriesForm(): Form
	{
		$form = $this->createForm();
		$type = $form->addSelect('documentType', 'ui.number_series.document_type', [
			'invoice' => 'ui.number_series.types.invoice',
			'proforma' => 'ui.number_series.types.proforma',
			'correction' => 'ui.number_series.types.correction',
		])->setOption('col', 'third');
		if ($this->series !== null) {
			// typ (i směr) řady se po založení nemění
			$type->setItems([$this->series->documentType => 'ui.number_series.types.' . ($this->series->direction === 'received' ? 'received' : $this->series->documentType)])
				->setDisabled()->setOmitted();
		}
		$form->addText('code', 'ui.number_series.code')->setRequired('validation.required')->setMaxLength(10)->setOption('col', 'third');
		$form->addText('name', 'ui.number_series.name')->setRequired('validation.required')->setMaxLength(100)->setOption('col', 'half');
		$format = $form->addText('format', 'ui.number_series.format')->setRequired('validation.required')->setMaxLength(50)
			->setOption('col', 'half')->setOption('description', 'ui.number_series.format_hint');
		$reset = $form->addSelect('resetPeriod', 'ui.number_series.reset_period', [
			'year' => 'ui.number_series.reset.year',
			'month' => 'ui.number_series.reset.month',
			'never' => 'ui.number_series.reset.never',
		])->setOption('col', 'third');
		if ($this->series?->hasNumbers) {
			$format->setDisabled()->setOption('description', 'ui.number_series.format_locked');
			$reset->setDisabled();
		}
		$form->addCheckbox('isDefault', 'ui.number_series.is_default')->setOption('col', 'half');
		$form->addCheckbox('active', 'ui.common.active')->setDefaultValue(true)->setOption('col', 'half');
		$form->addSubmit('send', 'ui.common.save');
		if ($this->series !== null) {
			$form->setDefaults($this->series->toArray());
		} else {
			$form->setDefaults(['format' => '{YY}11{NNNNNN}', 'resetPeriod' => 'year']);
		}
		$form->onSuccess[] = function (Form $form, array $values): void {
			$values += ['format' => $this->series?->format, 'resetPeriod' => $this->series?->resetPeriod, 'documentType' => $this->series->documentType ?? 'invoice'];
			$this->saveCatalog($form, fn() => $this->saveSeries->handle($this->tenant(), $this->series?->id, $values), 'numberSeries');
		};
		return $form;
	}


	/** navázání na číslo z předchozího systému */
	protected function createComponentLastNumberForm(): Form
	{
		$form = $this->createForm();
		$form->addText('periodKey', 'ui.number_series.period')->setRequired('validation.required')
			->setDefaultValue((new \DateTimeImmutable)->format('Y'))->setOption('description', 'ui.number_series.period_hint');
		$form->addInteger('lastNumber', 'ui.number_series.last_number')->setRequired('validation.required')
			->setOption('description', 'ui.number_series.last_number_hint');
		$form->addSubmit('send', 'ui.number_series.set_last_number');
		$form->onSuccess[] = function (Form $form, array $values): void {
			\assert($this->series !== null);
			try {
				$this->setLastNumber->handle($this->tenant(), $this->series->id, $values);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				return;
			} catch (DomainError $e) {
				$form->addError($this->errors->domain($e), false);
				return;
			}
			$this->flash('ui.number_series.flash.last_number_set');
			$this->redirect('this');
		};
		return $form;
	}


	public function handleDeleteSeries(int $id): void
	{
		try {
			$this->deleteSeries->handle($this->tenant(), $id);
		} catch (DomainError $e) {
			$this->failWith($e, 'numberSeries');
		}
		$this->flash('ui.settings.flash.deleted');
		$this->redirect('numberSeries');
	}


	// ---------------------------------------------------------------- e-maily (SMTP a šablony)

	public function renderMail(): void
	{
		$this->template->settings = $this->getMailSettings->handle($this->tenant());
		$this->template->templates = $this->mailTemplates->handle($this->tenant());
	}


	protected function createComponentMailForm(): Form
	{
		$settings = $this->getMailSettings->handle($this->tenant());
		$form = $this->createForm();
		$enabled = $form->addCheckbox('enabled', 'ui.mail.enabled')->setOption('section', 'ui.mail.section_smtp');
		$form->addText('smtpHost', 'ui.mail.smtp_host')->setMaxLength(255)->setOption('col', 'half')
			->addConditionOn($enabled, Form::Equal, true)->addRule(Form::Filled, 'validation.required');
		$form->addInteger('smtpPort', 'ui.mail.smtp_port')->setRequired('validation.required')->setOption('col', 'third')
			->addRule(Form::Range, 'validation.range', [1, 65535]);
		$form->addSelect('smtpEncryption', 'ui.mail.smtp_encryption', [
			'tls' => 'ui.mail.encryption.tls',
			'ssl' => 'ui.mail.encryption.ssl',
			'none' => 'ui.mail.encryption.none',
		])->setOption('col', 'third');
		$form->addText('smtpUsername', 'ui.mail.smtp_username')->setMaxLength(255)->setOption('col', 'half')
			->setHtmlAttribute('autocomplete', 'off');
		$form->addPassword('smtpPassword', 'ui.mail.smtp_password')->setMaxLength(255)->setOption('col', 'half')
			->setHtmlAttribute('autocomplete', 'new-password')
			->setOption('description', $settings->hasPassword ? 'ui.mail.smtp_password_stored' : 'ui.mail.smtp_password_hint');
		if ($settings->hasPassword) {
			$form->addCheckbox('clearPassword', 'ui.mail.clear_password');
		}
		$form->addEmail('fromEmail', 'ui.mail.from_email')->setOption('col', 'half')->setOption('section', 'ui.mail.section_sender')
			->addConditionOn($enabled, Form::Equal, true)->addRule(Form::Filled, 'validation.required');
		$form->addText('fromName', 'ui.mail.from_name')->setMaxLength(255)->setOption('col', 'half');
		$form->addEmail('replyTo', 'ui.mail.reply_to')->setOption('col', 'half');
		$form->addCheckbox('bccSelf', 'ui.mail.bcc_self');
		$form->addSubmit('send', 'ui.common.save');
		$form->setDefaults([
			'enabled' => $settings->enabled,
			'smtpHost' => $settings->smtpHost,
			'smtpPort' => $settings->smtpPort,
			'smtpEncryption' => $settings->smtpEncryption,
			'smtpUsername' => $settings->smtpUsername,
			'fromEmail' => $settings->fromEmail,
			'fromName' => $settings->fromName,
			'replyTo' => $settings->replyTo,
			'bccSelf' => $settings->bccSelf,
		]);
		$form->onSuccess[] = function (Form $form, array $values): void {
			try {
				$saved = $this->updateMailSettings->handle($this->tenant(), $values);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				return;
			}
			$this->flash('ui.mail.flash.saved');
			if (!$saved->enabled && $saved->smtpHost !== '') {
				$this->flash('ui.mail.flash.saved_disabled', 'warning');
			}
			$this->redirect('mail');
		};
		return $form;
	}


	/** zkušební e-mail na přihlašovací e-mail uživatele */
	public function handleTestEmail(): void
	{
		$email = $this->getUser()->getIdentity()?->getData()['email'] ?? null;
		if (!is_string($email) || $email === '') {
			$this->error();
		}
		try {
			$result = $this->testEmail->handle($this->tenant(), ['to' => $email]);
		} catch (DomainError $e) {
			$this->failWith($e, 'mail');
		}
		$result->ok
			? $this->flash('ui.mail.flash.test_sent', 'success', ['to' => $result->to])
			: $this->flash('ui.mail.flash.test_failed', 'error', ['error' => (string) $result->error]);
		$this->redirect('mail');
	}


	public function actionMailTemplate(string $type): void
	{
		try {
			$this->mailTemplate = $this->mailTemplates->get($this->tenant(), $type);
		} catch (DomainError $e) {
			$this->failWith($e, 'mail');
		}
		$this->template->item = $this->mailTemplate;
		// symbol jako hotový text {{klíč}} – složené závorky by Latte v šabloně vyhodnocovalo
		$this->template->placeholders = array_map(static fn(string $key): array => ['key' => $key, 'token' => '{{' . $key . '}}'], MailTemplateRenderer::Placeholders);
		$this->template->preview = null;
		$this->template->previewEmail = $this->userEmail();
		$this->template->mailUsable = $this->getMailSettings->handle($this->tenant())->usable;
	}


	protected function createComponentMailTemplateForm(): Form
	{
		\assert($this->mailTemplate !== null);
		$form = $this->createForm();
		$form->addText('subject', 'ui.mail.subject')->setRequired('validation.required')->setMaxLength(255);
		$form->addTextArea('bodyHtml', 'ui.mail.body_html', null, 14)->setRequired('validation.required')
			->setHtmlAttribute('class', 'font-mono text-xs')->setHtmlAttribute('data-placeholder-target', 'html')->setHtmlAttribute('data-html-editor', 'tall');
		$form->addTextArea('bodyText', 'ui.mail.body_text', null, 8)->setOption('description', 'ui.mail.body_text_hint')
			->setHtmlAttribute('class', 'font-mono text-xs')->setHtmlAttribute('data-placeholder-target', 'text');
		$form->addCheckbox('attachPdf', 'ui.mail.attach_pdf');
		$form->addSubmit('preview', 'ui.mail.preview')->setValidationScope([]);
		$form->addSubmit('sendPreview', 'ui.mail.preview_send')->setValidationScope([]);
		$form->addSubmit('send', 'ui.common.save');
		$this->redrawOnError($form, 'formArea');
		$form->setDefaults([
			'subject' => $this->mailTemplate->subject,
			'bodyHtml' => $this->mailTemplate->bodyHtml,
			'bodyText' => $this->mailTemplate->bodyText,
			'attachPdf' => $this->mailTemplate->attachPdf,
		]);
		$form->onSuccess[] = function (Form $form, array $values): void {
			\assert($this->mailTemplate !== null);
			if ($form->isSubmitted() === $form['sendPreview']) {
				// náhled návrhu (neuloženého) na e-mail přihlášeného uživatele
				$draft = (array) $form->getUntrustedValues('array');
				try {
					$result = $this->sendPreview->handle($this->tenant(), $this->mailTemplate->type, [
						'to' => $this->userEmail(), 'subject' => $draft['subject'] ?? null, 'bodyHtml' => $draft['bodyHtml'] ?? null, 'bodyText' => $draft['bodyText'] ?? null,
					]);
				} catch (ValidationFailed $e) {
					$this->errors->applyToForm($e, $form);
					return;
				} catch (MailSendFailed | DomainError $e) {
					$form->addError($this->errors->domain($e), false);
					return;
				}
				$this->flash('ui.mail.flash.preview_sent', 'success', ['to' => $result->to]);
				$this->redirect('this');
			}
			if ($form->isSubmitted() === $form['preview']) {
				// tlačítko bez validace: $values obsahuje jen pole z validation scope, návrh se bere z odeslaných dat
				$draft = (array) $form->getUntrustedValues('array');
				try {
					$this->template->preview = $this->previewMailTemplate->handle($this->tenant(), $this->mailTemplate->type, [
						'subject' => $draft['subject'] ?? null, 'bodyHtml' => $draft['bodyHtml'] ?? null, 'bodyText' => $draft['bodyText'] ?? null,
					]);
				} catch (ValidationFailed $e) {
					$this->errors->applyToForm($e, $form);
					return;
				}
				$this->isAjax() ? $this->redrawControl('preview') : null;
				return;
			}
			try {
				$this->updateMailTemplate->handle($this->tenant(), $this->mailTemplate->type, $values);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				return;
			}
			$this->flash('ui.mail.flash.template_saved');
			$this->redirect('mail');
		};
		return $form;
	}


	private function userEmail(): string
	{
		$email = $this->getUser()->getIdentity()?->getData()['email'] ?? null;
		return is_string($email) ? $email : '';
	}


	public function handleResetTemplate(string $type): void
	{
		try {
			$this->resetMailTemplate->handle($this->tenant(), $type);
		} catch (DomainError $e) {
			$this->failWith($e, 'mail');
		}
		$this->flash('ui.mail.flash.template_reset');
		$this->redirect('mail');
	}


	// ---------------------------------------------------------------- pomocné

	/** @param callable(): mixed $save */
	private function saveCatalog(Form $form, callable $save, string $listAction): void
	{
		try {
			$save();
		} catch (ValidationFailed $e) {
			$this->errors->applyToForm($e, $form);
			return;
		} catch (DomainError $e) {
			$form->addError($this->errors->domain($e), false);
			return;
		}
		$this->flash('ui.settings.flash.saved');
		$this->redirect($listAction);
	}


	/**
	 * @template T of object
	 * @param list<T> $items
	 * @return T
	 */
	private function findById(array $items, int $id): object
	{
		foreach ($items as $item) {
			if (property_exists($item, 'id') && $item->id === $id) {
				return $item;
			}
		}
		$this->error();
	}
}
