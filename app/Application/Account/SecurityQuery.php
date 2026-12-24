<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Shared\TenantContext;
use App\Model\Account\AccountRepository;


/** Stav zabezpečení přihlášení aktuálního uživatele (Můj účet → Zabezpečení). */
final class SecurityQuery
{
	public function __construct(
		private readonly AccountRepository $accounts,
	) {
	}


	public function handle(TenantContext $ctx): SecurityDto
	{
		$user = $this->accounts->getUser((int) $ctx->userId);
		$codes = array_filter($this->accounts->recoveryCodesOf($user->getId()), static fn($c) => !$c->isUsed());
		return new SecurityDto(
			$user->isTotpEnabled(),
			$user->getTotpEnabledAt()?->format(\DATE_ATOM),
			$user->isTotpEnabled() ? count($codes) : 0,
			array_map(PasskeyDto::from(...), $this->accounts->passkeysOf($user->getId())),
		);
	}
}
