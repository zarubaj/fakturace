<?php

declare(strict_types=1);

namespace App\Presentation\UI;

use Nette\Http\Session;
use Nette\Http\SessionSection;


/** Aktivní účet a firma na webu (session); přepíná se v hlavičce. */
final class TenantSession
{
	private SessionSection $section;


	public function __construct(Session $session)
	{
		$this->section = $session->getSection('tenant');
	}


	public function getAccountId(): ?int
	{
		$value = $this->section->get('accountId');
		return is_int($value) ? $value : null;
	}


	public function getCompanyId(): ?int
	{
		$value = $this->section->get('companyId');
		return is_int($value) ? $value : null;
	}


	public function set(int $accountId, ?int $companyId): void
	{
		$this->section->set('accountId', $accountId);
		$this->section->set('companyId', $companyId);
	}


	public function clear(): void
	{
		$this->section->remove();
	}
}
