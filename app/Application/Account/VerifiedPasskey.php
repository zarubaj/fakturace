<?php

declare(strict_types=1);

namespace App\Application\Account;


final readonly class VerifiedPasskey
{
	public function __construct(
		/** base64url */
		public string $credentialId,
		public string $record,
	) {
	}
}
