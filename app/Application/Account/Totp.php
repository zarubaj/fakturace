<?php

declare(strict_types=1);

namespace App\Application\Account;


/**
 * TOTP (RFC 6238, SHA-1, 6 číslic, 30 s) a záložní kódy. Klíč se ukládá jen zašifrovaný („zapečetěný“) –
 * aplikace ho drží jako neprůhledný řetězec, otevře ho jen implementace v Infrastructure.
 */
interface Totp
{
	/** nový náhodný klíč (zapečetěný pro uložení) */
	public function newSealedSecret(): string;


	/** klíč v base32 pro ruční zadání do aplikace */
	public function displaySecret(string $sealedSecret): string;


	/** otpauth:// URI pro QR kód */
	public function provisioningUri(string $sealedSecret, string $accountName, string $issuer): string;


	/** časový krok, ke kterému kód patří (tolerance ±1 krok); null = neplatný kód nebo klíč */
	public function matchStep(string $sealedSecret, string $code, \DateTimeImmutable $at): ?int;


	/** @return list<string> nové záložní kódy ve tvaru xxxxx-xxxxx */
	public function newRecoveryCodes(int $count): array;


	/** otisk záložního kódu pro uložení (nezávisí na velikosti písmen, mezerách a pomlčkách) */
	public function recoveryCodeHash(string $code): string;
}
