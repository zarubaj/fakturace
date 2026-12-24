<?php

declare(strict_types=1);

namespace App\Application\Mail;


/** Šifrování tajemství (heslo SMTP) klíčem aplikace; implementace v Infrastructure\Security. */
interface SecretSealer
{
	public function seal(string $plain): string;


	/** null = poškozený záznam nebo jiný šifrovací klíč aplikace */
	public function open(string $sealed): ?string;
}
