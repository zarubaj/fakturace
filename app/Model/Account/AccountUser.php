<?php

declare(strict_types=1);

namespace App\Model\Account;

use Doctrine\ORM\Mapping as ORM;


/** Členství uživatele v účtu; bez rolí (sloupec role je rezerva). */
#[ORM\Entity]
#[ORM\Table(name: 'account_user')]
class AccountUser
{
	#[ORM\Id]
	#[ORM\ManyToOne(targetEntity: Account::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Account $account;

	#[ORM\Id]
	#[ORM\ManyToOne(targetEntity: User::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private User $user;

	#[ORM\Column(type: 'string', length: 20, nullable: true)]
	private ?string $role = null;


	public function __construct(Account $account, User $user)
	{
		$this->account = $account;
		$this->user = $user;
	}


	public function getAccount(): Account
	{
		return $this->account;
	}


	public function getUser(): User
	{
		return $this->user;
	}


	public function getRole(): ?string
	{
		return $this->role;
	}
}
