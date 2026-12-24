<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Account\AccountRepository;
use App\Model\Shared\DomainError;


/** Nové záložní kódy (s potvrzením heslem); dosavadní přestanou platit. */
final class RegenerateRecoveryCodesHandler
{
	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly PasswordConfirmation $confirmation,
		private readonly Totp $totp,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/**
	 * @return list<string>
	 * @throws ValidationFailed password: password.invalid | DomainError totp.not_enabled
	 */
	public function handle(TenantContext $ctx, string $password): array
	{
		$this->confirmation->confirm($ctx, $password);
		return $this->transaction->run(function () use ($ctx): array {
			$user = $this->accounts->getUser((int) $ctx->userId);
			if (!$user->isTotpEnabled()) {
				throw new DomainError('totp.not_enabled');
			}
			$codes = RecoveryCodes::replace($this->accounts, $this->totp, $user, EnableTotpHandler::RecoveryCodes);
			$this->audit->record($ctx, 'user.recovery_codes_regenerated', 'user', $user->getId());
			return $codes;
		});
	}
}
