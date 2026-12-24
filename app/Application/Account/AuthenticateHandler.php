<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Shared\Transaction;
use App\Model\Account\AccountRepository;
use App\Model\Shared\DomainError;


/**
 * Přihlášení e-mailem a heslem s rate limitem (10 pokusů / 15 min na e-mail i IP). Se zapnutým TOTP vrátí
 * jen ověřené heslo (totpRequired) a přihlášení dokončí CompleteTotpLoginHandler.
 */
final class AuthenticateHandler
{
	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly PasswordHasher $hasher,
		private readonly LoginThrottle $throttle,
		private readonly Transaction $transaction,
		private readonly LoginService $login,
	) {
	}


	/**
	 * Hash pro neexistující e-mail: ověření trvá stejně dlouho jako u existujícího účtu (jinak by doba odpovědi
	 * prozradila, zda je e-mail registrovaný). Parametry argon2id jako NettePasswordHasher.
	 */
	private const TimingHash = '$argon2id$v=19$m=65536,t=4,p=1$NFVyVUt1akxRdlAzc2RIdg$GURupLPqU1C2rPIfTkfF0jvxdaw4lF2gsGPmFZ2ZWKk';


	/** @throws DomainError auth.throttled | auth.invalid_credentials | auth.no_account */
	public function handle(string $email, string $password, string $ip): AuthenticatedUser
	{
		$email = trim($email);
		$attempt = $this->throttle->attempt($email, $ip) ?? throw new DomainError('auth.throttled');
		$user = $this->accounts->findUserByEmail($email);
		$valid = $this->hasher->verify($password, $user?->getPasswordHash() ?? self::TimingHash);
		if ($user === null || !$valid) {
			throw new DomainError('auth.invalid_credentials');
		}
		$this->throttle->forget($attempt);
		$rehash = function () use ($user, $password): void {
			if ($this->hasher->needsRehash($user->getPasswordHash())) {
				$user->rehashPassword($this->hasher->hash($password));
			}
		};
		if ($user->isTotpEnabled()) {
			$this->transaction->run($rehash);
			return new AuthenticatedUser($user->getId(), $user->getEmail(), $user->getName(), $user->getSessionVersion(), [], totpRequired: true);
		}
		return $this->login->complete($user, $rehash);
	}
}
