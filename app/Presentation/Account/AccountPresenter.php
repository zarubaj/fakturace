<?php

declare(strict_types=1);

namespace App\Presentation\Account;

use App\Application\Account\ChangePasswordHandler;
use App\Application\Account\LogoutEverywhereHandler;
use App\Application\Company\CreateCompanyHandler;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\DomainError;
use App\Presentation\UI\FormFactory;
use App\Presentation\UI\SecuredPresenter;
use Nette\Application\UI\Form;
use Nette\Security\SimpleIdentity;


/**
 * Můj účet: firmy (přidat, přepnout), členové, změna hesla, odhlášení všude; zabezpečení přihlášení – TOTP
 * a passkey (AccountSecurity); OAuth aplikace a oprávnění (AccountOAuth).
 */
final class AccountPresenter extends SecuredPresenter
{
	use AccountOAuth;
	use AccountSecurity;


	public function __construct(
		private readonly CreateCompanyHandler $createCompany,
		private readonly ChangePasswordHandler $changePassword,
		private readonly LogoutEverywhereHandler $logoutEverywhere,
		private readonly FormFactory $forms,
	) {
		parent::__construct();
	}


	public function renderDefault(): void
	{
		$tenant = $this->tenant();
		$this->template->members = $this->accountQuery->members($tenant);
		$this->template->accountName = $this->accountQuery->accountName($tenant->accountId);
		$this->template->accountId = $tenant->accountId;
	}


	protected function createComponentCompanyForm(): Form
	{
		$form = $this->createForm();
		$this->forms->addCompanyFields($form, withVat: false);
		$form->addSubmit('send', 'ui.account.add_company');
		$form->onSuccess[] = function (Form $form, array $values): void {
			try {
				$company = $this->createCompany->handle($this->tenant(), $values);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				return;
			}
			$this->tenantSession->set($this->tenant()->accountId, $company->id);
			$this->flash('ui.account.flash.company_created', 'success', ['name' => $company->name]);
			$this->redirect(':Settings:company');
		};
		return $form;
	}


	protected function createComponentPasswordForm(): Form
	{
		$form = $this->createForm();
		$form->addPassword('currentPassword', 'ui.account.current_password')->setRequired('validation.required')
			->setHtmlAttribute('autocomplete', 'current-password');
		$form->addPassword('newPassword', 'ui.account.new_password')->setRequired('validation.required')
			->addRule(Form::MinLength, 'validation.password_min', \App\Application\Account\AccountInputs::MinPasswordLength)
			->setHtmlAttribute('autocomplete', 'new-password');
		$form->addSubmit('send', 'ui.account.change_password');
		$form->onSuccess[] = function (Form $form, array $values): void {
			try {
				$version = $this->changePassword->handle($this->tenant(), (string) $values['currentPassword'], (string) $values['newPassword']);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				return;
			}
			$this->refreshIdentity($version);
			$this->flash('ui.account.flash.password_changed');
			$this->redirect('this');
		};
		return $form;
	}


	public function handleLogoutEverywhere(): void
	{
		try {
			$this->logoutEverywhere->handle($this->tenant());
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->getUser()->logout(true);
		$this->tenantSession->clear();
		$this->flash('ui.account.flash.logged_out_everywhere', 'info');
		$this->redirect(':Sign:in');
	}


	/** aktuální přihlášení převezme novou verzi session (ostatní se odhlásí) */
	private function refreshIdentity(int $sessionVersion): void
	{
		$identity = $this->getUser()->getIdentity();
		if ($identity instanceof SimpleIdentity) {
			$identity->sessionVersion = $sessionVersion;
		}
	}
}
