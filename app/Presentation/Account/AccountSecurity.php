<?php

declare(strict_types=1);

namespace App\Presentation\Account;

use App\Application\Account\AddPasskeyHandler;
use App\Application\Account\DisableTotpHandler;
use App\Application\Account\EnableTotpHandler;
use App\Application\Account\RegenerateRecoveryCodesHandler;
use App\Application\Account\RemovePasskeyHandler;
use App\Application\Account\SecurityQuery;
use App\Application\Account\StartPasskeyRegistrationHandler;
use App\Application\Account\StartTotpSetupHandler;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\DomainError;
use Nette\Application\UI\Form;
use Nette\Application\UI\Multiplier;


/**
 * Můj účet → Zabezpečení: dvoufázové ověření (TOTP: zapnutí přes QR kód a první kód, záložní kódy, vypnutí
 * heslem) a passkey (přidání přes WebAuthn v prohlížeči, odebrání).
 */
trait AccountSecurity
{
	#[\Nette\DI\Attributes\Inject]
	public SecurityQuery $security;

	#[\Nette\DI\Attributes\Inject]
	public StartTotpSetupHandler $startTotp;

	#[\Nette\DI\Attributes\Inject]
	public EnableTotpHandler $enableTotp;

	#[\Nette\DI\Attributes\Inject]
	public DisableTotpHandler $disableTotp;

	#[\Nette\DI\Attributes\Inject]
	public RegenerateRecoveryCodesHandler $regenerateCodes;

	#[\Nette\DI\Attributes\Inject]
	public StartPasskeyRegistrationHandler $startPasskey;

	#[\Nette\DI\Attributes\Inject]
	public AddPasskeyHandler $addPasskey;

	#[\Nette\DI\Attributes\Inject]
	public RemovePasskeyHandler $removePasskey;


	/** @param bool $setup zobrazit zapnutí TOTP (QR kód) */
	public function renderSecurity(bool $setup = false): void
	{
		$security = $this->security->handle($this->tenant());
		$this->template->security = $security;
		$this->template->setup = null;
		if ($setup && !$security->totpEnabled) {
			$section = $this->totpSetupSection();
			$sealed = $section->get('secret');
			try {
				$setupDto = $this->startTotp->handle($this->tenant(), (string) $this->translator->translate('ui.app.name'), is_string($sealed) ? $sealed : null);
			} catch (DomainError $e) {
				$this->failWith($e, 'security');
			}
			$section->set('secret', $setupDto->sealedSecret);
			$this->template->setup = $setupDto;
		}
		// záložní kódy se ukážou jen jednou (po zapnutí nebo vygenerování)
		$this->template->recoveryCodes = $this->getFlashSession()->get('recoveryCodes');
		$this->getFlashSession()->remove('recoveryCodes');
	}


	protected function createComponentTotpEnableForm(): Form
	{
		$form = $this->createForm();
		$form->addText('code', 'ui.security.totp_code')->setRequired('validation.required')->setMaxLength(7)
			->setHtmlAttribute('autocomplete', 'one-time-code')->setHtmlAttribute('inputmode', 'numeric')
			->setOption('description', 'ui.security.totp_code_hint');
		$form->addPassword('password', 'ui.security.password_confirm')->setRequired('validation.required')
			->setHtmlAttribute('autocomplete', 'current-password');
		$form->addSubmit('send', 'ui.security.totp_enable');
		$form->onSuccess[] = function (Form $form, array $values): void {
			$sealed = $this->totpSetupSection()->get('secret');
			if (!is_string($sealed)) {
				$this->redirect('security', ['setup' => true]);
			}
			try {
				$codes = $this->enableTotp->handle($this->tenant(), $sealed, (string) $values['code'], (string) $values['password']);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				return;
			} catch (DomainError $e) {
				$this->failWith($e, 'security');
			}
			$this->totpSetupSection()->remove();
			$this->getFlashSession()->set('recoveryCodes', $codes);
			$this->flash('ui.security.flash.totp_enabled');
			$this->redirect('security');
		};
		return $form;
	}


	protected function createComponentTotpDisableForm(): Form
	{
		return $this->passwordConfirmForm('ui.security.totp_disable', function (string $password): void {
			$this->disableTotp->handle($this->tenant(), $password);
			$this->flash('ui.security.flash.totp_disabled', 'info');
		});
	}


	protected function createComponentRecoveryCodesForm(): Form
	{
		return $this->passwordConfirmForm('ui.security.recovery_regenerate', function (string $password): void {
			$this->getFlashSession()->set('recoveryCodes', $this->regenerateCodes->handle($this->tenant(), $password));
			$this->flash('ui.security.flash.recovery_regenerated');
		});
	}


	/** přidání passkey: název + současné heslo + odpověď prohlížeče (assets/js/passkey.ts) ve skrytém poli */
	protected function createComponentPasskeyForm(): Form
	{
		$form = $this->createForm();
		$form->addText('name', 'ui.security.passkey_name')->setRequired('validation.required')->setMaxLength(100)
			->setOption('description', 'ui.security.passkey_name_hint');
		$form->addPassword('password', 'ui.security.password_confirm')->setRequired('validation.required')
			->setHtmlAttribute('autocomplete', 'current-password');
		$form->addHidden('credential');
		$form->addSubmit('send', 'ui.security.passkey_add');
		$form->onSuccess[] = function (Form $form, array $values): void {
			try {
				$passkey = $this->addPasskey->handle(
					$this->tenant(),
					$this->passkeyRelyingParty(),
					$this->takePasskeyState('register'),
					(string) $values['credential'],
					(string) $values['name'],
					(string) $values['password'],
				);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				return;
			} catch (DomainError $e) {
				$form->addError($this->errors->domain($e), false);
				return;
			}
			$this->flash('ui.security.flash.passkey_added', 'success', ['name' => $passkey->name]);
			$this->redirect('security');
		};
		return $form;
	}


	/** volby pro navigator.credentials.create (JSON) */
	public function handlePasskeyOptions(): void
	{
		$this->sendPasskeyOptions('register', fn() => $this->startPasskey->handle($this->tenant(), $this->passkeyRelyingParty()));
	}


	/**
	 * odebrání passkey: formulář s heslem v dialogu u každého passkey (passkeyRemoveForm-<id>)
	 * @return Multiplier<Form>
	 */
	protected function createComponentPasskeyRemoveForm(): Multiplier
	{
		return new Multiplier(fn(string $id): Form => $this->passwordConfirmForm('ui.security.passkey_remove', function (string $password) use ($id): void {
			$this->removePasskey->handle($this->tenant(), (int) $id, $password);
			$this->flash('ui.security.flash.passkey_removed', 'info');
		}));
	}


	/** @param \Closure(string): void $onSuccess */
	private function passwordConfirmForm(string $submit, \Closure $onSuccess): Form
	{
		$form = $this->createForm();
		$form->addPassword('password', 'ui.security.password_confirm')->setRequired('validation.required')
			->setHtmlAttribute('autocomplete', 'current-password');
		$form->addSubmit('send', $submit);
		$form->onSuccess[] = function (Form $form, array $values) use ($onSuccess): void {
			try {
				$onSuccess((string) $values['password']);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				return;
			} catch (DomainError $e) {
				$this->failWith($e, 'security');
			}
			$this->redirect('security');
		};
		return $form;
	}


	private function totpSetupSection(): \Nette\Http\SessionSection
	{
		return $this->getSession('totpSetup')->setExpiration('15 minutes');
	}
}
