<?php

declare(strict_types=1);

namespace App\Presentation\UI;

use App\Application\Account\AccountQuery;
use App\Application\Account\PasskeyChallenge;
use App\Application\Account\PasskeyRelyingParty;
use App\Application\Registry\RegistrySubjectDto;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Localization\Translator;


abstract class BasePresenter extends Presenter
{
	#[\Nette\DI\Attributes\Inject]
	public Translator $translator;

	#[\Nette\DI\Attributes\Inject]
	public ErrorMapper $errors;

	#[\Nette\DI\Attributes\Inject]
	public AccountQuery $accountQuery;


	/**
	 * Přihlášení platí, jen dokud sedí verze session z DB (odhlášení všude, změna hesla) – ve všech presenterech,
	 * nejen v zabezpečené části: jinak by stará session dál schvalovala souhlasy OAuth (OAuth:authorize).
	 */
	protected function startup(): void
	{
		// session hned na začátku (CSRF, flash), ne až při vykreslení po odeslání hlaviček; API ji nezakládá (common.neon)
		$this->getSession()->start();
		parent::startup();
		$user = $this->getUser();
		if (!$user->isLoggedIn()) {
			return;
		}
		try {
			$current = $this->accountQuery->user((int) $user->getId())['sessionVersion'];
		} catch (NotFound) {
			$current = null;
		}
		if ($current === null || ($user->getIdentity()?->getData()['sessionVersion'] ?? null) !== $current) {
			$user->logout(true);
			$this->flash('ui.sign.flash.session_expired', 'info');
		}
	}


	/**
	 * flash zpráva přes translátor
	 * @param array<string, mixed> $params
	 */
	public function flash(string $key, string $type = 'success', array $params = []): void
	{
		$this->flashMessage((string) $this->translator->translate($key, $params), $type);
	}


	/** formulář s translátorem a CSRF ochranou (GET filtry bez ochrany) */
	protected function createForm(bool $protect = true): Form
	{
		$form = new Form;
		$form->setTranslator($this->translator);
		if ($protect) {
			$form->addProtection('ui.form.csrf_expired');
		}
		return $form;
	}


	/**
	 * pohyby, které vyhověly pravidlu plateb, ale jeho kategorii nešlo přiřadit
	 * @param list<string> $rules
	 */
	protected function flashSkippedRules(int $count, array $rules): void
	{
		if ($count > 0) {
			$this->flash('ui.rule.flash.skipped', 'warning', ['skipped' => $count, 'rules' => implode(', ', $rules)]);
		}
	}


	/** chyby AJAX formuláře (validace i chyby přidané v onSuccess): překreslit snippet s formulářem, jinak by se nezobrazily */
	protected function redrawOnError(Form $form, string $snippet): void
	{
		$form->onError[] = function () use ($snippet): void {
			if ($this->isAjax()) {
				$this->redrawControl($snippet);
			}
		};
	}


	/**
	 * přesměrování, u AJAX požadavku jen překreslení snippetů a payload s URL pro Naja
	 * @param array<string, mixed> $args
	 */
	protected function redirectOrRedraw(string $destination, array $args = [], string ...$snippets): void
	{
		if ($this->isAjax() && $snippets !== []) {
			foreach ($snippets as $snippet) {
				$this->redrawControl($snippet);
			}
			$this->payload->postGet = true;
			$this->payload->url = $this->link($destination, $args);
			return;
		}
		$this->redirect($destination, $args);
	}


	/**
	 * odpověď signálu aresLookup! (tlačítko u IČO, assets/js/ares.ts): {subject} nebo {error} s přeloženou chybou
	 * @param \Closure(): RegistrySubjectDto $lookup
	 */
	protected function sendRegistryLookup(\Closure $lookup): never
	{
		try {
			$this->sendJson(['subject' => $lookup()->toArray()]);
		} catch (ValidationFailed $e) {
			$error = $this->errors->fieldMessage($e->errors[0]);
		} catch (NotFound) {
			$error = (string) $this->translator->translate('ui.ares.not_found');
		} catch (DomainError $e) {
			$error = $this->errors->domain($e);
		}
		$this->getHttpResponse()->setCode(422);
		$this->sendJson(['error' => $error]);
	}


	/** passkey patří doméně, na které uživatel web otevřel (RP ID = host, origin = schéma + host + port) */
	protected function passkeyRelyingParty(): PasskeyRelyingParty
	{
		$url = $this->getHttpRequest()->getUrl();
		return new PasskeyRelyingParty($url->getHost(), rtrim($url->getHostUrl(), '/'), (string) $this->translator->translate('ui.app.name'));
	}


	/**
	 * volby WebAuthn pro prohlížeč (assets/js/passkey.ts); stav ceremonie zůstane v session do odeslání formuláře
	 * @param \Closure(): PasskeyChallenge $start
	 */
	protected function sendPasskeyOptions(string $ceremony, \Closure $start): never
	{
		$challenge = $start();
		$this->passkeySection()->set($ceremony, $challenge->state);
		$this->sendJson($challenge->options);
	}


	/** stav ceremonie (jednorázový – po přečtení se smaže) */
	protected function takePasskeyState(string $ceremony): string
	{
		$state = $this->passkeySection()->get($ceremony);
		$this->passkeySection()->remove($ceremony);
		return is_string($state) ? $state : '';
	}


	private function passkeySection(): \Nette\Http\SessionSection
	{
		return $this->getSession('passkey')->setExpiration('5 minutes');
	}


	protected function beforeRender(): void
	{
		parent::beforeRender();
		$this->template->setTranslator($this->translator);
		if ($this->isAjax()) {
			$this->redrawControl('flashesArea');
			$this->redrawControl('flashes');
		}
	}
}
