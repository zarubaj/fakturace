<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Shared\TenantContext;
use App\Application\Shared\ValidationFailed;
use App\Model\Account\AccountRepository;
use App\Model\Shared\DomainError;


/**
 * Potvrzení citlivé akce heslem přihlášeného uživatele (změna hesla, TOTP, passkey, záložní kódy) se stejným
 * limitem pokusů jako přihlášení (na e-mail) – ukradená session tak nemůže heslo hádat bez omezení.
 * Volat MIMO transakci akce: neúspěšný pokus musí zůstat zapsaný i po rollbacku.
 */
final class PasswordConfirmation
{
	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly PasswordHasher $hasher,
		private readonly LoginThrottle $throttle,
	) {
	}


	/** @throws ValidationFailed password.invalid (pole $field) | DomainError auth.throttled */
	public function confirm(TenantContext $ctx, string $password, string $field = 'password'): void
	{
		$user = $this->accounts->getUser((int) $ctx->userId);
		$attempt = $this->throttle->attempt($user->getEmail(), null) ?? throw new DomainError('auth.throttled');
		if (!$this->hasher->verify($password, $user->getPasswordHash())) {
			throw ValidationFailed::field($field, 'password.invalid');
		}
		$this->throttle->forget($attempt);
	}
}
