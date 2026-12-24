<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Account\AccountRepository;


/** Změna hesla zneplatní ostatní přihlášení (sessionVersion) i OAuth tokeny vydané na uživatele. */
final class ChangePasswordHandler
{
	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly PasswordHasher $hasher,
		private readonly PasswordConfirmation $confirmation,
		private readonly UserTokenRevocation $tokens,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @return int nová verze session (aktuální přihlášení ji převezme) */
	public function handle(TenantContext $ctx, string $currentPassword, string $newPassword): int
	{
		if (mb_strlen($newPassword) < AccountInputs::MinPasswordLength) {
			throw ValidationFailed::field('newPassword', 'password.too_short', ['min' => AccountInputs::MinPasswordLength]);
		}
		$this->confirmation->confirm($ctx, $currentPassword, 'currentPassword');
		return $this->transaction->run(function () use ($ctx, $newPassword): int {
			$user = $this->accounts->getUser((int) $ctx->userId);
			$user->changePassword($this->hasher->hash($newPassword));
			// tokeny OAuth klientů vydané na uživatele (AI agent, aplikace) – uniklý token po změně hesla neplatí
			$this->tokens->revokeAll($user->getId());
			$this->audit->record($ctx, 'user.password_changed', 'user', $user->getId());
			return $user->getSessionVersion();
		});
	}
}
