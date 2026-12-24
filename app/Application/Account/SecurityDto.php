<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Shared\Dto;
use App\Application\Shared\ListOf;


/** Zabezpečení přihlášení uživatele: dvoufázové ověření (TOTP) a passkey. */
final readonly class SecurityDto extends Dto
{
	/** @param list<PasskeyDto> $passkeys */
	public function __construct(
		public bool $totpEnabled,
		public ?string $totpEnabledAt,
		/** nepoužité záložní kódy */
		public int $recoveryCodesLeft,
		#[ListOf(PasskeyDto::class)]
		public array $passkeys,
	) {
	}
}
