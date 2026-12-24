<?php

declare(strict_types=1);

namespace App\Presentation\Account;

use App\Application\OAuth\OAuthAdministration;
use App\Application\OAuth\OAuthClientDto;
use App\Application\Shared\ValidationFailed;
use App\Model\Shared\DomainError;
use Nette\Application\UI\Form;


/** Nastavení → Aplikace (OAuth klienti, allowlist CIMD, CIMD klienti) a Můj účet → Přidělená oprávnění. */
trait AccountOAuth
{
	#[\Nette\DI\Attributes\Inject]
	public OAuthAdministration $oauth;

	private ?OAuthClientDto $client = null;


	public function renderApplications(): void
	{
		$clients = $this->oauth->listClients($this->tenant());
		$this->template->registered = array_values(array_filter($clients, static fn($c) => $c->kind === 'registered'));
		$this->template->cimd = array_values(array_filter($clients, static fn($c) => $c->kind === 'cimd'));
		$this->template->sources = $this->oauth->listSources($this->tenant());
		$this->template->issuer = rtrim($this->getHttpRequest()->getUrl()->getBaseUrl(), '/');
	}


	public function actionApplication(?int $id = null): void
	{
		if ($id !== null) {
			try {
				$this->client = $this->oauth->getClient($this->tenant(), $id);
			} catch (DomainError $e) {
				$this->failWith($e, 'applications');
			}
		}
		$this->template->client = $this->client;
		$this->template->secret = $this->getFlashSession()->get('clientSecret');
		$this->getFlashSession()->remove('clientSecret');
	}


	protected function createComponentClientForm(): Form
	{
		$form = $this->createForm();
		$form->addText('name', 'ui.oauth_client.name')->setRequired('validation.required')->setMaxLength(255);
		$form->addCheckbox('confidential', 'ui.oauth_client.confidential')->setOption('description', 'ui.oauth_client.confidential_hint');
		$form->addTextArea('redirectUris', 'ui.oauth_client.redirect_uris', null, 3)->setOption('description', 'ui.oauth_client.redirect_uris_hint');
		$scopes = array_combine(OAuthAdministration::Scopes, array_map(static fn($s) => 'ui.oauth.scopes.' . $s, OAuthAdministration::Scopes));
		$form->addCheckboxList('scopes', 'ui.oauth_client.scopes', $scopes)->setRequired('validation.required')->setOption('skip', false);
		$form->addCheckbox('active', 'ui.common.active')->setDefaultValue(true);
		$form->addSubmit('send', 'ui.common.save');
		if ($this->client !== null) {
			$form->setDefaults([
				'name' => $this->client->name,
				'confidential' => $this->client->confidential,
				'redirectUris' => implode("\n", $this->client->redirectUris),
				'scopes' => $this->client->scopes,
				'active' => $this->client->active,
			]);
		} else {
			$form->setDefaults(['scopes' => OAuthAdministration::Scopes]);
		}
		$form->onSuccess[] = function (Form $form, array $values): void {
			$values['redirectUris'] = array_values(array_filter(array_map('trim', preg_split('~\R~', (string) $values['redirectUris']) ?: [])));
			try {
				$result = $this->oauth->saveClient($this->tenant(), $this->client?->id, $values);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				return;
			}
			if ($result['secret'] !== null) {
				$this->getFlashSession()->set('clientSecret', $result['secret']);
			}
			$this->flash('ui.settings.flash.saved');
			$this->redirect('application', $result['client']->id);
		};
		return $form;
	}


	public function handleRegenerateSecret(int $id): void
	{
		try {
			$this->getFlashSession()->set('clientSecret', $this->oauth->regenerateSecret($this->tenant(), $id));
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->redirect('application', $id);
	}


	public function handleRefreshMetadata(int $id): void
	{
		try {
			$this->oauth->refreshMetadata($this->tenant(), $id);
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash('ui.oauth_client.flash.metadata_refreshed');
		$this->redirect('this');
	}


	protected function createComponentSourceForm(): Form
	{
		$form = $this->createForm();
		$form->addText('hostPattern', 'ui.oauth_source.host_pattern')->setRequired('validation.required')
			->setOption('description', 'ui.oauth_source.host_pattern_hint');
		$form->addSubmit('send', 'ui.oauth_source.add');
		$form->onSuccess[] = function (Form $form, array $values): void {
			try {
				$this->oauth->addSource($this->tenant(), (string) $values['hostPattern']);
			} catch (ValidationFailed $e) {
				$this->errors->applyToForm($e, $form);
				return;
			}
			$this->flash('ui.oauth_source.flash.added');
			$this->redirect('applications');
		};
		return $form;
	}


	public function handleToggleSource(int $id, bool $enabled): void
	{
		try {
			$this->oauth->setSourceEnabled($this->tenant(), $id, $enabled);
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->redirect('applications');
	}


	public function handleDeleteSource(int $id): void
	{
		try {
			$this->oauth->deleteSource($this->tenant(), $id);
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash('ui.settings.flash.deleted');
		$this->redirect('applications');
	}


	public function renderGrants(): void
	{
		$this->template->grants = $this->oauth->listGrants($this->tenant());
	}


	public function handleRevokeGrant(int $id): void
	{
		try {
			$this->oauth->revokeGrant($this->tenant(), $id);
		} catch (DomainError $e) {
			$this->failWith($e);
		}
		$this->flash('ui.oauth_grant.flash.revoked');
		$this->redirect('grants');
	}
}
