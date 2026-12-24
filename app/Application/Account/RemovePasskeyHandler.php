<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Account\AccountRepository;
use App\Model\Shared\NotFound;


/** Odebrání passkey potvrzené heslem (ukradená session jinak odebere majiteli způsob přihlášení). */
final class RemovePasskeyHandler
{
	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly PasswordConfirmation $confirmation,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @throws NotFound passkey jiného uživatele | ValidationFailed password: password.invalid | DomainError auth.throttled */
	public function handle(TenantContext $ctx, int $id, string $password): void
	{
		$this->confirmation->confirm($ctx, $password);
		$this->transaction->run(function () use ($ctx, $id): void {
			$passkey = $this->accounts->getPasskey((int) $ctx->userId, $id);
			$this->audit->record($ctx, 'user.passkey_removed', 'user', (int) $ctx->userId, ['passkey' => $id, 'name' => $passkey->getName()]);
			$this->accounts->remove($passkey);
		});
	}
}
