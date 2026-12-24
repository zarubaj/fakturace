<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Shared\Transaction;
use App\Model\Account\AccountRepository;
use App\Model\Shared\NotFound;


/** Vypnutí TOTP správcem (konzole user:totp-reset) – uživatel ztratil telefon i záložní kódy. */
final class ResetTotpHandler
{
	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly Transaction $transaction,
	) {
	}


	/**
	 * @return bool false = TOTP nebylo zapnuté
	 * @throws NotFound uživatel neexistuje
	 */
	public function handle(string $email): bool
	{
		$user = $this->accounts->findUserByEmail($email) ?? throw NotFound::entity('user', $email);
		if (!$user->isTotpEnabled()) {
			return false;
		}
		$this->transaction->run(function () use ($user): void {
			$user->disableTotp();
			RecoveryCodes::remove($this->accounts, $user);
		});
		return true;
	}
}
