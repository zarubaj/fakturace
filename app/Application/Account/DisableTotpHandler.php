<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Account\AccountRepository;


/** Vypnutí TOTP (s potvrzením heslem); záložní kódy se smažou. */
final class DisableTotpHandler
{
	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly PasswordConfirmation $confirmation,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @throws ValidationFailed password: password.invalid */
	public function handle(TenantContext $ctx, string $password): void
	{
		$this->confirmation->confirm($ctx, $password);
		$this->transaction->run(function () use ($ctx): void {
			$user = $this->accounts->getUser((int) $ctx->userId);
			if (!$user->isTotpEnabled()) {
				return;
			}
			$user->disableTotp();
			RecoveryCodes::remove($this->accounts, $user);
			$this->audit->record($ctx, 'user.totp_disabled', 'user', $user->getId());
		});
	}
}
