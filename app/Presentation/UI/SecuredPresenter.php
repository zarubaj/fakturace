<?php

declare(strict_types=1);

namespace App\Presentation\UI;

use App\Application\Company\CompanySummaryDto;
use App\Application\Company\ListCompaniesQuery;
use App\Application\Registry\LookupBusinessRegistryQuery;
use App\Application\Shared\Forbidden;
use App\Application\Shared\TenantContext;
use App\Model\Audit\AuditChannel;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use Nette\Application\BadRequestException;


/**
 * Přihlášený uživatel v aktivním účtu a firmě. Verzi session kontroluje BasePresenter, tady členství v účtu; sestavuje TenantContext pro aplikační služby.
 */
abstract class SecuredPresenter extends BasePresenter
{
	#[\Nette\DI\Attributes\Inject]
	public TenantSession $tenantSession;

	#[\Nette\DI\Attributes\Inject]
	public \App\Application\Vat\ListVatRegistrationsQuery $vatRegistrationsQuery;

	#[\Nette\DI\Attributes\Inject]
	public ListCompaniesQuery $listCompanies;

	#[\Nette\DI\Attributes\Inject]
	public LookupBusinessRegistryQuery $lookupRegistry;

	private ?TenantContext $tenant = null;

	/** @var list<CompanySummaryDto> */
	private array $companies = [];


	protected function startup(): void
	{
		parent::startup();
		$user = $this->getUser();
		if (!$user->isLoggedIn()) {
			if ($user->getLogoutReason() === \Nette\Security\User::LogoutInactivity) {
				$this->flash('ui.sign.flash.inactivity', 'info');
			}
			$this->redirect(':Sign:in', ['backlink' => $this->storeRequest()]);
		}
		// verzi session (odhlášení všude, změna hesla) ověřil BasePresenter::startup – neplatná = nepřihlášen
		$userId = (int) $user->getId();

		$accountId = $this->tenantSession->getAccountId();
		if ($accountId === null || !$this->accountQuery->isMember($accountId, $userId)) {
			$accounts = $this->accountQuery->accountsOfUser($userId);
			if ($accounts === []) {
				$this->logout();
			}
			$accountId = $accounts[0]['id'];
			$this->tenantSession->set($accountId, null);
		}
		$base = new TenantContext($accountId, $userId, null, AuditChannel::Web);
		$this->companies = $this->listCompanies->handle($base);
		$companyIds = array_map(static fn(CompanySummaryDto $c): int => $c->id, $this->companies);
		$companyId = $this->tenantSession->getCompanyId();
		if ($companyId === null || !in_array($companyId, $companyIds, true)) {
			$companyId = $companyIds[0] ?? null;
			$this->tenantSession->set($accountId, $companyId);
		}
		$this->tenant = $companyId === null ? $base : $base->withCompany($companyId);
	}


	protected function tenant(): TenantContext
	{
		return $this->tenant ?? throw new \LogicException('Tenant ještě není sestaven.');
	}


	/** přepnutí firmy v hlavičce */
	public function handleSwitchCompany(int $companyId): void
	{
		foreach ($this->companies as $company) {
			if ($company->id === $companyId) {
				$this->tenantSession->set($this->tenant()->accountId, $companyId);
				$this->flash('ui.layout.company_switched', 'info', ['name' => $company->name]);
				$this->redirect(':Dashboard:default');
			}
		}
		$this->error();
	}


	/** přepnutí účtu (uživatel ve více účtech) */
	public function handleSwitchAccount(int $accountId): void
	{
		if (!$this->accountQuery->isMember($accountId, (int) $this->getUser()->getId())) {
			$this->error();
		}
		$this->tenantSession->set($accountId, null);
		$this->redirect(':Dashboard:default');
	}


	/** ARES podle IČO pro formuláře firmy a kontaktu (JSON) */
	public function handleAresLookup(string $ico = ''): void
	{
		$this->sendRegistryLookup(fn() => $this->lookupRegistry->handle($this->tenant(), ['ico' => $ico]));
	}


	/**
	 * @param array<string, mixed> $args
	 * Společné ošetření výjimek služeb mimo formuláře: nenalezeno → 404, ostatní doménové → flash.
	 * @return never
	 */
	protected function failWith(DomainError $e, string $destination = 'this', array $args = []): void
	{
		if ($e instanceof NotFound) {
			throw new BadRequestException('', 404, $e);
		}
		if ($e instanceof Forbidden) {
			throw new BadRequestException('', 403, $e);
		}
		$this->flashMessage($this->errors->domain($e), 'error');
		$this->redirect($destination, $args);
	}


	protected function beforeRender(): void
	{
		parent::beforeRender();
		$tenant = $this->tenant();
		$this->template->companies = $this->companies;
		$this->template->activeCompanyId = $tenant->companyId;
		$this->template->activeCompany = array_values(array_filter($this->companies, static fn($c) => $c->id === $tenant->companyId))[0] ?? null;
		$this->template->accounts = $this->accountQuery->accountsOfUser((int) $tenant->userId);
		$this->template->activeAccountId = $tenant->accountId;
		$this->template->userName = $this->getUser()->getIdentity()?->getData()['name'] ?? '';
		// menu „Opravné daňové doklady“ jen firmě, která má (nebo měla) registraci plátce DPH, „DPH“ i identifikované osobě
		$registrations = $tenant->companyId !== null ? $this->vatRegistrationsQuery->handle($tenant)->registrations : [];
		$this->template->hasCorrections = array_filter($registrations, static fn($r) => $r->status === 'payer') !== [];
		$this->template->hasVatRegistration = $registrations !== [];
	}


	/** @return never */
	private function logout(string $flash = 'ui.sign.flash.logged_out'): void
	{
		$this->getUser()->logout(true);
		$this->tenantSession->clear();
		$this->flash($flash, 'info');
		$this->redirect(':Sign:in');
	}
}
