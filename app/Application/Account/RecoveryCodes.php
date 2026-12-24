<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Model\Account\AccountRepository;
use App\Model\Account\RecoveryCode;
use App\Model\Account\User;


/** Výměna záložních kódů uživatele (staré, i nepoužité, přestanou platit). */
final class RecoveryCodes
{
	/** @return list<string> */
	public static function replace(AccountRepository $accounts, Totp $totp, User $user, int $count): array
	{
		self::remove($accounts, $user);
		$codes = $totp->newRecoveryCodes($count);
		foreach ($codes as $code) {
			$accounts->add(new RecoveryCode($user, $totp->recoveryCodeHash($code)));
		}
		return $codes;
	}


	public static function remove(AccountRepository $accounts, User $user): void
	{
		foreach ($accounts->recoveryCodesOf($user->getId()) as $old) {
			$accounts->remove($old);
		}
	}
}
