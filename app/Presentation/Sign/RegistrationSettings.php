<?php

declare(strict_types=1);

namespace App\Presentation\Sign;


/**
 * Veřejná registrace (/registrace): parametr registration.enabled, v Dockeru proměnná REGISTRATION_ENABLED
 * (0/false/no/off = vypnuto; nenastavená = zapnuto). Vypnutá registrace skryje odkaz a stránka přesměruje
 * na přihlášení; další uživatele pak přidává `bin/console user:add`.
 */
final class RegistrationSettings
{
	public function __construct(
		public readonly bool $enabled = true,
	) {
	}


	/** hodnota proměnné prostředí: nenastavená / prázdná / nečitelná = zapnuto */
	public static function fromEnv(string|false $value): self
	{
		if ($value === false || trim($value) === '') {
			return new self(true);
		}
		return new self(filter_var(trim($value), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true);
	}
}
