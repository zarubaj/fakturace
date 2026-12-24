<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Account\AccountRepository;
use App\Model\Account\AccountUser;
use App\Model\Account\User;
use App\Model\Audit\AuditChannel;


/**
 * Další uživatel účtu (jen z CLI user:add). Existující uživatel se jen přidá do účtu;
 * nový bez hesla dostane vygenerované dočasné heslo.
 */
final class AddUserToAccountHandler
{
	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly PasswordHasher $hasher,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @return array{userId: int, created: bool, password: ?string} vygenerované heslo (jen nový uživatel bez hesla) */
	public function handle(int $accountId, string $email, ?string $password = null, ?string $name = null): array
	{
		if (filter_var(trim($email), FILTER_VALIDATE_EMAIL) === false) {
			throw ValidationFailed::field('email', 'email');
		}
		if ($password !== null && mb_strlen($password) < AccountInputs::MinPasswordLength) {
			throw ValidationFailed::field('password', 'password.too_short', ['min' => AccountInputs::MinPasswordLength]);
		}
		return $this->transaction->run(function () use ($accountId, $email, $password, $name): array {
			$account = $this->accounts->get($accountId);
			$user = $this->accounts->findUserByEmail($email);
			$generated = null;
			$created = false;
			if ($user === null) {
				if ($password === null) {
					$password = $generated = rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'Ab'), '=');
				}
				$user = new User($email, $name ?? explode('@', $email)[0], $this->hasher->hash($password));
				$this->accounts->add($user);
				$created = true;
			} elseif ($this->accounts->isMember($accountId, $user->getId())) {
				throw ValidationFailed::field('email', 'user.already_member');
			}
			$this->accounts->add(new AccountUser($account, $user));
			$this->transaction->flush();
			$this->audit->record(new TenantContext($accountId, null, null, AuditChannel::Cli), 'account.user_added', 'user', $user->getId(), ['email' => $user->getEmail()]);
			return ['userId' => $user->getId(), 'created' => $created, 'password' => $generated];
		});
	}
}
