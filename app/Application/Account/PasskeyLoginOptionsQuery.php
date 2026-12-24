<?php

declare(strict_types=1);

namespace App\Application\Account;


/** Výzva pro přihlášení passkey (bez e-mailu – prohlížeč nabídne passkey pro tento web). */
final class PasskeyLoginOptionsQuery
{
	public function __construct(
		private readonly PasskeyCeremony $ceremony,
	) {
	}


	public function handle(PasskeyRelyingParty $rp): PasskeyChallenge
	{
		return $this->ceremony->loginOptions($rp);
	}
}
