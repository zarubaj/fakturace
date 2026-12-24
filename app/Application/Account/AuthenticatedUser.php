<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Shared\Dto;


final readonly class AuthenticatedUser extends Dto
{
	/** @param list<int> $accountIds */
	public function __construct(
		public int $userId,
		public string $email,
		public string $name,
		public int $sessionVersion,
		/** účty uživatele (první = výchozí) */
		public array $accountIds,
		/** heslo platí, ale přihlášení dokončí až kód TOTP (CompleteTotpLoginHandler) – accountIds jsou prázdné */
		public bool $totpRequired = false,
	) {
	}
}
