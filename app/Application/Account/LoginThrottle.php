<?php

declare(strict_types=1);

namespace App\Application\Account;


/**
 * Rate limit ověření hesla / TOTP: N neúspěšných pokusů za okno na e-mail i na IP. Pokus se zapíše ještě před
 * ověřením (attempt) – souběžné požadavky tak limit nepřekročí; úspěšný se odebere (forget).
 */
interface LoginThrottle
{
	/**
	 * zapíše pokus a vrátí jeho ID, nebo null, když je limit vyčerpaný (pokus se pak nepočítá)
	 * @param string|null $ip null = jen limit na e-mail (potvrzení heslem v přihlášené části)
	 */
	public function attempt(string $email, ?string $ip): ?int;


	/** úspěšný pokus se do limitu nepočítá */
	public function forget(int $attemptId): void;


	/** po přihlášení: vynulovat neúspěšné pokusy e-mailu */
	public function clear(string $email): void;
}
