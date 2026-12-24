<?php

declare(strict_types=1);

namespace App\Application\Account;


/**
 * Zneplatnění OAuth tokenů vydaných na uživatele (authorization code flow: access, refresh, nevyzvednuté kódy) –
 * po změně hesla a odhlášení všude. Souhlasy zůstávají (klient se znovu autorizuje), tokeny aplikací účtu
 * (client credentials, bez uživatele) se nemění.
 */
interface UserTokenRevocation
{
	public function revokeAll(int $userId): void;
}
