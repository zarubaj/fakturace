<?php

declare(strict_types=1);

namespace App\Presentation\Sign;

use App\Application\Account\AccountInputs;
use App\Application\Account\AuthenticatedUser;
use App\Application\Account\AuthenticateHandler;
use App\Application\Account\CompleteTotpLoginHandler;
use App\Application\Account\PasskeyLoginHandler;
use App\Application\Account\PasskeyLoginOptionsQuery;
use App\Application\Account\RegisterAccountHandler;
use App\Application\Mail\SecretSealer;
use App\Application\Registry\LookupBusinessRegistryQuery;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\DomainError;
use App\Presentation\UI\BasePresenter;
use App\Presentation\UI\FormFactory;
use App\Presentation\UI\RememberMe;
use App\Presentation\UI\TenantSession;
use Nette\Application\Attributes\Persistent;
use Nette\Application\UI\Form;
use Nette\Http\Session;
use Nette\Security\SimpleIdentity;


/**
 * Přihlášení (e-mail + heslo, případně kód TOTP jako druhý krok; nebo passkey; „zůstat přihlášen“ 30 dní)
 * a registrace: účet + uživatel + první firma (2 kroky); registraci lze vypnout v konfiguraci (RegistrationSettings).
 */
final class SignPresenter extends BasePresenter
{
	#[Persistent]
	public string $backlink = '';


	public function __construct(
		private readonly AuthenticateHandler $authenticate,
		private readonly RegisterAccountHandler $register,
		private readonly TenantSession $tenantSession,
		private readonly Session $session,
		private readonly FormFactory $forms,
		private readonly LookupBusinessRegistryQuery $lookupRegistry,
		private readonly CompleteTotpLoginHandler $completeTotp,
		private readonly PasskeyLoginOptionsQuery $passkeyOptions,
		private readonly PasskeyLoginHandler $passkeyLogin,
		private readonly RegistrationSettings $registration,
		private readonly SecretSealer $sealer,
	) {
		parent::__construct();
	}


	public function actionIn(): void
	{
		if ($this->getUser()->isLoggedIn()) {
			$this->redirect(':Dashboard:default');
		}
		$this->template->registrationEnabled = $this->registration->enabled;
	}


	public function actionUp(int $step = 1): void
	{
		if ($this->getUser()->isLoggedIn()) {
			$this->redirect(':Dashboard:default');
		}
		if (!$this->registration->enabled) {
			$this->flash('ui.sign.flash.registration_disabled', 'info');
			$this->redirect('in');
		}
		if ($step === 2 && $this->signupSection()->get('user') === null) {
			$this->redirect('up', ['step' => 1]);
		}
		$this->template->step = $step;
	}


	/** druhý krok přihlášení: kód z aplikace nebo záložní kód (heslo už je ověřené) */
	public function actionTwoFactor(): void
	{
		if ($this->getUser()->isLoggedIn()) {
			$this->redirect(':Dashboard:default');
		}
		if (!is_int($this->twoFactorSection()->get('userId'))) {
			$this->redirect('in');
		}
	}


	/** volby pro přihlášení passkey (JSON pro navigator.credentials.get) */
	public function handlePasskeyOptions(): void
	{
		$this->sendPasskeyOptions('login', fn() => $this->passkeyOptions->handle($this->passkeyRelyingParty()));
	}


	/** ARES v 2. kroku registrace – jen s rozpracovanou registrací (ne veřejný proxy rejstříku) */
	public function handleAresLookup(string $ico = ''): void
	{
		$this->requireRegistration();
		if ($this->signupSection()->get('user') === null) {
			$this->error('', 403);
		}
		$this->sendRegistryLookup(fn() => $this->lookupRegistry->lookup($ico));
	}


	public function actionOut(): void
	{
		// odhlášení jen z vlastní stránky nebo zadáním adresy – odkaz / obrázek na cizím webu (logout CSRF) ne
		$site = $this->getHttpRequest()->getHeader('Sec-Fetch-Site');
		if ($site !== null && !in_array($site, ['same-origin', 'none'], true)) {
			$this->redirect(':Dashboard:default');
		}
		RememberMe::remember($this->getHttpResponse(), false);
		$this->getUser()->logout(true);
		$this->tenantSession->clear();
		$this->flash('ui.sign.flash.logged_out', 'info');
		$this->redirect('in');
	}


	protected function createComponentSignInForm(): Form
	{
		$form = $this->createForm();
		$form->addEmail('email', 'ui.sign.email')
			->setRequired('validation.required')
			->setHtmlAttribute('autocomplete', 'username')
			->setHtmlAttribute('autofocus');
		$form->addPassword('password', 'ui.sign.password')
			->setRequired('validation.required')
			->setHtmlAttribute('autocomplete', 'current-password');
		$form->addCheckbox('remember', 'ui.sign.remember');
		$form->addSubmit('send', 'ui.sign.submit_in');
		$form->onSuccess[] = function (Form $form, array $values): void {
			try {
				$auth = $this->authenticate->handle((string) $values['email'], (string) $values['password'], $this->remoteAddress());
			} catch (DomainError $e) {
				$form->addError($this->errors->domain($e), false);
				return;
			}
			if ($auth->totpRequired) {
				$this->session->regenerateId();
				$this->twoFactorSection()->set('userId', $auth->userId);
				$this->twoFactorSection()->set('remember', (bool) $values['remember']);
				$this->redirect('twoFactor');
			}
			$this->finishLogin($auth, (bool) $values['remember']);
		};
		return $form;
	}


	protected function createComponentTwoFactorForm(): Form
	{
		$form = $this->createForm();
		$code = $form->addText('code', 'ui.sign.two_factor_code')
			->setRequired('validation.required')
			->setMaxLength(20)
			->setOption('description', 'ui.sign.two_factor_hint')
			->setHtmlAttribute('autocomplete', 'one-time-code')
			->setHtmlAttribute('autocapitalize', 'off')
			->setHtmlAttribute('spellcheck', 'false')
			->setHtmlAttribute('autofocus');
		$form->addSubmit('send', 'ui.sign.two_factor_submit');
		$form->onSuccess[] = function (Form $form, array $values) use ($code): void {
			$userId = $this->twoFactorSection()->get('userId');
			if (!is_int($userId)) {
				$this->redirect('in');
			}
			try {
				$auth = $this->completeTotp->handle($userId, (string) $values['code'], $this->remoteAddress());
			} catch (DomainError $e) {
				$code->addError($this->errors->domain($e), false);
				return;
			}
			$remember = (bool) $this->twoFactorSection()->get('remember');
			$this->twoFactorSection()->remove();
			$this->finishLogin($auth, $remember);
		};
		return $form;
	}


	/** odpověď prohlížeče na výzvu passkey (assets/js/passkey.ts ji vloží do skrytého pole a formulář odešle) */
	protected function createComponentPasskeyLoginForm(): Form
	{
		$form = $this->createForm();
		$form->addHidden('credential');
		$form->addHidden('remember');
		$form->addSubmit('send', 'ui.passkey.sign_in');
		$form->onSuccess[] = function (Form $form, array $values): void {
			try {
				$auth = $this->passkeyLogin->handle($this->passkeyRelyingParty(), $this->takePasskeyState('login'), (string) $values['credential']);
			} catch (DomainError $e) {
				$form->addError($this->errors->domain($e), false);
				return;
			}
			$this->finishLogin($auth, $values['remember'] === '1');
		};
		return $form;
	}


	/**
	 * Registrační formuláře a ARES jen v akci up se zapnutou registrací – Nette jinak zpracuje odeslání komponenty
	 * v libovolné akci presenteru (např. POST /prihlaseni?do=signUpUserForm-submit), kontrola v actionUp nestačí.
	 */
	private function requireRegistration(): void
	{
		if ($this->getAction() !== 'up' || !$this->registration->enabled) {
			$this->error('', 404);
		}
	}


	protected function createComponentSignUpUserForm(): Form
	{
		$this->requireRegistration();
		$form = $this->createForm();
		$form->addText('name', 'ui.sign.name')->setRequired('validation.required')->setMaxLength(255);
		$form->addEmail('email', 'ui.sign.email')->setRequired('validation.required')->setHtmlAttribute('autocomplete', 'username');
		$form->addPassword('password', 'ui.sign.password')
			->setRequired('validation.required')
			->addRule(Form::MinLength, 'validation.password_min', AccountInputs::MinPasswordLength)
			->setOption('description', 'ui.sign.password_hint')
			->setHtmlAttribute('autocomplete', 'new-password');
		$form->addSubmit('send', 'ui.sign.next');
		$saved = $this->signupSection()->get('user');
		if (is_array($saved)) {
			$form->setDefaults(['name' => $saved['name'] ?? '', 'email' => $saved['email'] ?? '']);
		}
		$form->onSuccess[] = function (Form $form, array $values): void {
			// heslo mezi kroky jen zašifrované klíčem aplikace (session leží na disku serveru)
			$this->signupSection()->set('user', [
				'name' => (string) $values['name'],
				'email' => (string) $values['email'],
				'password' => $this->sealer->seal((string) $values['password']),
			]);
			$this->redirect('up', ['step' => 2]);
		};
		return $form;
	}


	protected function createComponentSignUpCompanyForm(): Form
	{
		$this->requireRegistration();
		$form = $this->createForm();
		$this->forms->addCompanyFields($form, withVat: false);
		$form->addSubmit('back', 'ui.common.back')->setValidationScope([])->onClick[] = fn() => $this->redirect('up', ['step' => 1]);
		$form->addSubmit('send', 'ui.sign.submit_up');
		$form->onSuccess[] = function (Form $form, array $values): void {
			if ($form->isSubmitted() !== $form['send']) {
				return;
			}
			$user = $this->signupSection()->get('user');
			$password = is_array($user) && is_string($user['password'] ?? null) ? $this->sealer->open($user['password']) : null;
			if (!is_array($user) || $password === null) {
				$this->redirect('up', ['step' => 1]);
			}
			try {
				$result = $this->register->handle([
					'name' => $user['name'],
					'email' => $user['email'],
					'password' => $password,
					'company' => $values,
				], ip: $this->remoteAddress());
			} catch (ValidationFailed $e) {
				$fields = array_map(static fn($err) => $err->field, $e->errors);
				if (array_intersect($fields, ['email', 'password', 'name']) !== []) {
					$this->flashMessage($this->errors->fieldMessage($e->errors[0]), 'error');
					$this->redirect('up', ['step' => 1]);
				}
				$this->errors->applyToForm($e, $form, 'company.');
				return;
			} catch (DomainError $e) {
				$form->addError($this->errors->domain($e), false);
				return;
			}
			$this->signupSection()->remove();
			$auth = $this->authenticate->handle((string) $user['email'], $password, $this->remoteAddress());
			$this->login($auth, false);
			$this->tenantSession->set($result['accountId'], $result['companyId']);
			$this->flash('ui.sign.flash.registered');
			$this->redirect(':Dashboard:default');
		};
		return $form;
	}


	/** @return never */
	private function finishLogin(AuthenticatedUser $auth, bool $remember): void
	{
		$this->login($auth, $remember);
		$this->restoreRequest($this->backlink);
		$this->redirect(':Dashboard:default');
	}


	private function remoteAddress(): string
	{
		return (string) $this->getHttpRequest()->getRemoteAddress();
	}


	private function login(AuthenticatedUser $auth, bool $remember): void
	{
		// „zůstat přihlášen“: cookie session i přihlášení 30 dní; jinak cookie do zavření prohlížeče
		// (session běží od začátku požadavku – mění se jen platnost cookie, gc_maxlifetime je v konfiguraci)
		// bez „zůstat přihlášen“: odhlášení po 8 h nečinnosti i v otevřeném prohlížeči (ukradená cookie neplatí 30 dní)
		$this->getUser()->setExpiration($remember ? '30 days' : '8 hours');
		$this->getUser()->login(new SimpleIdentity($auth->userId, [], [
			'email' => $auth->email,
			'name' => $auth->name,
			'sessionVersion' => $auth->sessionVersion,
		]));
		$this->session->regenerateId();
		RememberMe::remember($this->getHttpResponse(), $remember);
		if ($remember) {
			// tato odpověď: cookie session hned s platností 30 dní (další požadavky nastaví RememberMe::apply)
			$this->getHttpResponse()->setCookie($this->session->getName(), (string) $this->session->getId(), RememberMe::Expiration, '/', null, null, true, 'Lax');
		}
		$this->tenantSession->set($auth->accountIds[0], null);
	}


	private function twoFactorSection(): \Nette\Http\SessionSection
	{
		return $this->session->getSection('twoFactor')->setExpiration('10 minutes');
	}


	private function signupSection(): \Nette\Http\SessionSection
	{
		return $this->session->getSection('signup')->setExpiration('30 minutes');
	}
}
