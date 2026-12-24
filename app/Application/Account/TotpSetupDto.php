<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Shared\Dto;


/** Rozpracované zapnutí TOTP: klíč se uloží až po ověření prvního kódu (EnableTotpHandler). */
final readonly class TotpSetupDto extends Dto
{
	public function __construct(
		/** zapečetěný klíč – adaptér ho vrátí při potvrzení */
		public string $sealedSecret,
		/** base32 pro ruční zadání */
		public string $secret,
		public string $uri,
		public string $qrSvg,
	) {
	}
}
