<?php

declare(strict_types=1);

namespace App\Presentation\OAuth;

use App\Adapter\Http\PsrBridge;
use App\Adapter\Http\PsrResponse;
use App\Infrastructure\OAuth\AuthorizationFlow;
use App\Infrastructure\OAuth\CimdResolver;
use App\Presentation\UI\BasePresenter;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\RequestTypes\AuthorizationRequestInterface;
use Nette\Application\UI\Form;
use Nette\Http\Session;


/**
 * /oauth/authorize: přihlášený uživatel vidí název a zdroj aplikace, požadovaná oprávnění a vybere účet.
 * Mezi zobrazením a potvrzením se v session drží jen parametry požadavku (JSON, klíč v hidden poli formuláře)
 * a při potvrzení se požadavek ověří znovu. CIMD klient (client_id = URL) se ověřuje až po přihlášení.
 */
final class OAuthPresenter extends BasePresenter
{
	private ?AuthorizationRequestInterface $authRequest = null;

	/** @var array<string, mixed> parametry ověřeného požadavku (query) */
	private array $authQuery = [];


	public function __construct(
		private readonly AuthorizationFlow $flow,
		private readonly PsrBridge $psr,
		private readonly Session $session,
	) {
		parent::__construct();
	}


	public function actionAuthorize(): void
	{
		$loggedIn = $this->getUser()->isLoggedIn();
		$key = $this->getHttpRequest()->getPost('requestKey');
		if (is_string($key) && $key !== '') {
			$stored = $this->section()->get($key);
			$query = is_string($stored) ? json_decode($stored, true) : null;
			if (!$loggedIn || !is_array($query)) {
				$this->showError('invalid_request');
				return;
			}
			/** @var array<string, mixed> $query */
			$this->validateRequest($query);
			return;
		}

		/** @var array<string, mixed> $query */
		$query = $this->getHttpRequest()->getQuery();
		$clientId = is_string($query['client_id'] ?? null) ? $query['client_id'] : '';
		// CIMD: metadata se stahují až pro přihlášeného uživatele (žádný požadavek na cizí URL bez přihlášení)
		if (!$loggedIn && CimdResolver::isCimdClientId($clientId)) {
			$this->redirect(':Sign:in', ['backlink' => $this->storeRequest()]);
		}
		if (!$this->validateRequest($query)) {
			return;
		}
		if (!$loggedIn) {
			$this->redirect(':Sign:in', ['backlink' => $this->storeRequest()]);
		}
	}


	/** @param array<string, mixed> $query */
	private function validateRequest(array $query): bool
	{
		$userId = $this->getUser()->isLoggedIn() ? (int) $this->getUser()->getId() : null;
		try {
			$this->authRequest = $this->flow->validate($this->psr->toPsr($this->getHttpRequest())->withQueryParams($query), $userId);
		} catch (OAuthServerException $e) {
			// chybný klient / redirect_uri se nepřesměrovává zpět, jen zobrazí
			$this->showError($e->getErrorType(), $e->getHint() ?? $e->getMessage());
			return false;
		}
		$this->authQuery = $query;
		return true;
	}


	public function renderAuthorize(): void
	{
		if ($this->authRequest === null || isset($this->template->error)) {
			return;
		}
		$userId = (int) $this->getUser()->getId();
		$this->template->app = $this->flow->describe($this->authRequest);
		$this->template->accounts = $this->flow->eligibleAccounts($this->authRequest, $userId);
		if ($this->template->accounts === []) {
			// CIMD klient mimo allowlist zdrojů (nebo cizí registrovaný klient)
			$this->showError('invalid_client', (string) $this->translator->translate('ui.oauth.not_allowed'));
		}
	}


	protected function createComponentConsentForm(): Form
	{
		$form = $this->createForm();
		$accounts = [];
		if ($this->authRequest !== null && $this->getUser()->isLoggedIn()) {
			foreach ($this->flow->eligibleAccounts($this->authRequest, (int) $this->getUser()->getId()) as $account) {
				$accounts[$account['id']] = $account['name'];
			}
		}
		$form->addSelect('accountId', 'ui.oauth.account', $accounts)->setTranslator(null);
		$key = bin2hex(random_bytes(12));
		if ($this->authRequest !== null && !$this->getHttpRequest()->isMethod('POST')) {
			$this->section()->set($key, json_encode($this->authQuery, JSON_THROW_ON_ERROR));
		}
		$form->addHidden('requestKey', $key);
		$form->addSubmit('deny', 'ui.oauth.deny');
		$form->addSubmit('approve', 'ui.oauth.approve');
		$form->onSuccess[] = function (Form $form, array $values): void {
			if ($this->authRequest === null || !$this->getUser()->isLoggedIn()) {
				$this->error();
			}
			$approved = $form->isSubmitted() === $form['approve'];
			try {
				$response = $this->flow->complete($this->authRequest, (int) $this->getUser()->getId(), (int) $values['accountId'], $approved, $this->psr->response());
			} catch (OAuthServerException $e) {
				$this->showError($e->getErrorType(), $e->getHint() ?? $e->getMessage());
				return;
			}
			$this->section()->remove((string) $values['requestKey']);
			$this->sendResponse(new PsrResponse($response));
		};
		return $form;
	}


	private function showError(string $code, string $detail = ''): void
	{
		$this->getHttpResponse()->setCode(400);
		$this->template->error = $code;
		$this->template->errorDetail = $detail;
	}


	private function section(): \Nette\Http\SessionSection
	{
		return $this->session->getSection('oauth')->setExpiration('15 minutes');
	}
}
