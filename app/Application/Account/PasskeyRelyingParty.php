<?php

declare(strict_types=1);

namespace App\Application\Account;


/** Kdo passkey vydává: RP ID (doména webu), origin požadavku (https://doména[:port]) a název pro prohlížeč. */
final readonly class PasskeyRelyingParty
{
	public function __construct(
		public string $id,
		public string $origin,
		public string $name,
	) {
	}
}
