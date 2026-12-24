<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Model\Shared\DomainError;


/**
 * WebAuthn ceremonie (registrace a přihlášení passkey). Stav ceremonie (výzva, volby) drží adaptér mezi
 * dvěma požadavky (session) a vrací ho při ověření; záznam credentialu je pro aplikaci neprůhledný JSON.
 */
interface PasskeyCeremony
{
	/** @param list<string> $excludeCredentialIds už registrované passkey uživatele (base64url) */
	public function registrationOptions(PasskeyRelyingParty $rp, string $userHandle, string $userName, string $displayName, array $excludeCredentialIds): PasskeyChallenge;


	/** @throws DomainError passkey.invalid */
	public function verifyRegistration(PasskeyRelyingParty $rp, string $state, string $credentialJson): VerifiedPasskey;


	/** přihlášení bez e-mailu (discoverable credential, výběr passkey v prohlížeči) */
	public function loginOptions(PasskeyRelyingParty $rp): PasskeyChallenge;


	/** ID credentialu (base64url) z odpovědi prohlížeče, null = nečitelná odpověď */
	public function credentialIdOf(string $credentialJson): ?string;


	/**
	 * @return string nový záznam credentialu (čítač, příznaky)
	 * @throws DomainError passkey.invalid
	 */
	public function verifyLogin(PasskeyRelyingParty $rp, string $state, string $credentialJson, string $record, string $userHandle): string;
}
