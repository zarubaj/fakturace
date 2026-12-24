<?php

declare(strict_types=1);

namespace App\Application\Account;


/** Volby pro navigator.credentials.create/get (JSON pro prohlížeč) a stav ceremonie, který si adaptér uloží. */
final readonly class PasskeyChallenge
{
	/** @param array<string, mixed> $options */
	public function __construct(
		public array $options,
		public string $state,
	) {
	}
}
