<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Shared\TenantContext;
use App\Model\Account\AccountRepository;
use App\Model\Shared\NotFound;


/** Čtení účtů a členů pro UI (přepínač, Můj účet, souhlasová obrazovka OAuth). */
final class AccountQuery
{
	public function __construct(
		private readonly AccountRepository $accounts,
	) {
	}


	/** @return list<array{id: int, name: string}> */
	public function accountsOfUser(int $userId): array
	{
		return array_map(static fn($a) => ['id' => $a->getId(), 'name' => $a->getName()], $this->accounts->accountsOfUser($userId));
	}


	/** @return list<array{id: int, name: string, email: string, lastLoginAt: ?string}> */
	public function members(TenantContext $ctx): array
	{
		return array_map(static fn($u) => [
			'id' => $u->getId(),
			'name' => $u->getName(),
			'email' => $u->getEmail(),
			'lastLoginAt' => $u->getLastLoginAt()?->format(\DATE_ATOM),
		], $this->accounts->membersOf($ctx->accountId));
	}


	/** @return array{id: int, name: string, email: string, sessionVersion: int} */
	public function user(int $userId): array
	{
		$u = $this->accounts->getUser($userId);
		return ['id' => $u->getId(), 'name' => $u->getName(), 'email' => $u->getEmail(), 'sessionVersion' => $u->getSessionVersion()];
	}


	public function isMember(int $accountId, int $userId): bool
	{
		return $this->accounts->isMember($accountId, $userId);
	}


	/** @throws NotFound */
	public function accountName(int $accountId): string
	{
		return $this->accounts->get($accountId)->getName();
	}
}
