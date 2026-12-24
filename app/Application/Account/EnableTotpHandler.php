<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Account\AccountRepository;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/**
 * Zapnutí TOTP po ověření kódu z aplikace a hesla (ukradená session jinak zamkne majitele mimo účet); vrací nové
 * záložní kódy (zobrazí se jen jednou).
 */
final class EnableTotpHandler
{
	public const int RecoveryCodes = 10;


	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly Totp $totp,
		private readonly PasswordConfirmation $confirmation,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	/**
	 * @param string $sealedSecret klíč ze StartTotpSetupHandler
	 * @return list<string> záložní kódy
	 * @throws ValidationFailed code: totp.invalid | password: password.invalid | DomainError totp.already_enabled | auth.throttled
	 */
	public function handle(TenantContext $ctx, string $sealedSecret, string $code, string $password): array
	{
		$this->confirmation->confirm($ctx, $password);
		$now = $this->clock->now();
		$step = $this->totp->matchStep($sealedSecret, str_replace(' ', '', trim($code)), $now);
		if ($step === null) {
			throw ValidationFailed::field('code', 'totp.invalid');
		}
		return $this->transaction->run(function () use ($ctx, $sealedSecret, $step, $now): array {
			$user = $this->accounts->getUser((int) $ctx->userId);
			if ($user->isTotpEnabled()) {
				throw new DomainError('totp.already_enabled');
			}
			$user->enableTotp($sealedSecret, $step, $now);
			$codes = RecoveryCodes::replace($this->accounts, $this->totp, $user, self::RecoveryCodes);
			$this->audit->record($ctx, 'user.totp_enabled', 'user', $user->getId());
			return $codes;
		});
	}
}
