<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Model\Account\Account;
use App\Model\Account\AccountRepository;
use App\Model\Account\AccountUser;
use App\Model\Account\Passkey;
use App\Model\Account\RecoveryCode;
use App\Model\Account\User;
use App\Model\Shared\NotFound;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;


final class DoctrineAccountRepository implements AccountRepository
{
	public function __construct(
		private readonly EntityManagerInterface $em,
	) {
	}


	public function get(int $id): Account
	{
		return $this->em->find(Account::class, $id) ?? throw NotFound::entity('account', $id);
	}


	public function getUser(int $id): User
	{
		return $this->em->find(User::class, $id) ?? throw NotFound::entity('user', $id);
	}


	public function findUserByEmail(string $email): ?User
	{
		return $this->em->getRepository(User::class)->findOneBy(['email' => User::normalizeEmail($email)]);
	}


	public function isMember(int $accountId, int $userId): bool
	{
		return $this->em->getRepository(AccountUser::class)->count(['account' => $accountId, 'user' => $userId]) > 0;
	}


	public function accountsOfUser(int $userId): array
	{
		/** @var list<Account> */
		return $this->em->createQueryBuilder()
			->select('a')
			->from(Account::class, 'a')
			->join(AccountUser::class, 'au', 'WITH', 'au.account = a')
			->where('au.user = :user')
			->setParameter('user', $userId)
			->orderBy('a.name')
			->getQuery()
			->getResult();
	}


	public function membersOf(int $accountId): array
	{
		/** @var list<User> */
		return $this->em->createQueryBuilder()
			->select('u')
			->from(User::class, 'u')
			->join(AccountUser::class, 'au', 'WITH', 'au.user = u')
			->where('au.account = :account')
			->setParameter('account', $accountId)
			->orderBy('u.name')
			->getQuery()
			->getResult();
	}


	public function add(Account|User|AccountUser|Passkey|RecoveryCode $entity): void
	{
		$this->em->persist($entity);
	}


	public function remove(Passkey|RecoveryCode $entity): void
	{
		$this->em->remove($entity);
	}


	public function passkeysOf(int $userId): array
	{
		/** @var list<Passkey> */
		return $this->em->getRepository(Passkey::class)->findBy(['user' => $userId], ['id' => 'ASC']);
	}


	public function getPasskey(int $userId, int $id): Passkey
	{
		return $this->em->getRepository(Passkey::class)->findOneBy(['id' => $id, 'user' => $userId]) ?? throw NotFound::entity('passkey', $id);
	}


	public function findPasskeyByCredentialId(string $credentialId): ?Passkey
	{
		return $this->em->getRepository(Passkey::class)->findOneBy(['credentialId' => $credentialId]);
	}


	public function recoveryCodesOf(int $userId): array
	{
		/** @var list<RecoveryCode> */
		return $this->em->getRepository(RecoveryCode::class)->findBy(['user' => $userId], ['id' => 'ASC']);
	}


	public function lockForUpdate(User|RecoveryCode $entity): void
	{
		$this->em->refresh($entity, LockMode::PESSIMISTIC_WRITE);
	}
}
