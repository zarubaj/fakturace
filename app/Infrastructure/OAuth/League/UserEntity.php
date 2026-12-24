<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth\League;

use League\OAuth2\Server\Entities\Traits\EntityTrait;
use League\OAuth2\Server\Entities\UserEntityInterface;


/** Identita v tokenu: uživatel v konkrétním účtu („<userId>:<accountId>“). */
final class UserEntity implements UserEntityInterface
{
	use EntityTrait;


	public function __construct(int $userId, int $accountId)
	{
		$this->setIdentifier($userId . ':' . $accountId);
	}


	/** @return non-empty-string */
	public static function identifier(int $userId, int $accountId): string
	{
		return $userId . ':' . $accountId;
	}


	/** @return array{userId: ?int, accountId: int}|null */
	public static function parse(string $identifier): ?array
	{
		if (preg_match('~^(\d+):(\d+)$~D', $identifier, $m)) {
			return ['userId' => (int) $m[1], 'accountId' => (int) $m[2]];
		}
		if (preg_match('~^client:(\d+)$~D', $identifier, $m)) {
			return ['userId' => null, 'accountId' => (int) $m[1]];
		}
		return null;
	}
}
