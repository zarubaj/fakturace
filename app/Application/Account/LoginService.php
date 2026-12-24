<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Shared\Transaction;
use App\Model\Account\AccountRepository;
use App\Model\Account\User;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/** Dokončení přihlášení (heslo, heslo + TOTP, passkey): členství v účtu, čas přihlášení, vynulování rate limitu. */
final class LoginService
{
	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly LoginThrottle $throttle,
		private readonly Transaction $transaction,
		private readonly Clock $clock,
	) {
	}


	/**
	 * @param (\Closure(): void)|null $inTransaction další změny uživatele v téže transakci
	 * @throws DomainError auth.no_account
	 */
	public function complete(User $user, ?\Closure $inTransaction = null): AuthenticatedUser
	{
		$accounts = $this->accounts->accountsOfUser($user->getId());
		if ($accounts === []) {
			throw new DomainError('auth.no_account');
		}
		$this->throttle->clear($user->getEmail());
		$this->transaction->run(function () use ($user, $inTransaction): void {
			if ($inTransaction !== null) {
				$inTransaction();
			}
			$user->loggedIn($this->clock->now());
		});
		return new AuthenticatedUser(
			$user->getId(),
			$user->getEmail(),
			$user->getName(),
			$user->getSessionVersion(),
			array_map(static fn($a) => $a->getId(), $accounts),
		);
	}
}
