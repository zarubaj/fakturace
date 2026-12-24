<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Application\Account\PasswordHasher;
use Nette\Security\Passwords;


/** argon2id přes Nette\Security\Passwords */
final class NettePasswordHasher implements PasswordHasher
{
	private Passwords $passwords;


	public function __construct()
	{
		$this->passwords = new Passwords(PASSWORD_ARGON2ID);
	}


	public function hash(string $password): string
	{
		return $this->passwords->hash($password);
	}


	public function verify(string $password, string $hash): bool
	{
		return $this->passwords->verify($password, $hash);
	}


	public function needsRehash(string $hash): bool
	{
		return $this->passwords->needsRehash($hash);
	}
}
