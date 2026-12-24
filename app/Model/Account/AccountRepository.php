<?php

declare(strict_types=1);

namespace App\Model\Account;

use App\Model\Shared\NotFound;


interface AccountRepository
{
	/** @throws NotFound */
	public function get(int $id): Account;


	/** @throws NotFound */
	public function getUser(int $id): User;


	public function findUserByEmail(string $email): ?User;


	public function isMember(int $accountId, int $userId): bool;


	/** @return list<Account> účty uživatele podle názvu */
	public function accountsOfUser(int $userId): array;


	/** @return list<User> */
	public function membersOf(int $accountId): array;


	public function add(Account|User|AccountUser|Passkey|RecoveryCode $entity): void;


	public function remove(Passkey|RecoveryCode $entity): void;


	/** @return list<Passkey> passkey uživatele od nejstaršího */
	public function passkeysOf(int $userId): array;


	/** @throws NotFound passkey neexistuje nebo patří jinému uživateli */
	public function getPasskey(int $userId, int $id): Passkey;


	public function findPasskeyByCredentialId(string $credentialId): ?Passkey;


	/** @return list<RecoveryCode> */
	public function recoveryCodesOf(int $userId): array;


	/**
	 * Načte aktuální stav z DB a zamkne řádek (SELECT … FOR UPDATE) do konce transakce – jednorázové hodnoty
	 * (krok TOTP, záložní kód) tak nejde spotřebovat dvěma souběžnými požadavky.
	 */
	public function lockForUpdate(User|RecoveryCode $entity): void;
}
