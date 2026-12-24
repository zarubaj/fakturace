<?php

declare(strict_types=1);

namespace App\Model\Account;

use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Timestamps;
use Doctrine\ORM\Mapping as ORM;


/** Tenant – vlastní uživatele, firmy a kontakty. */
#[ORM\Entity]
#[ORM\Table(name: 'account')]
class Account implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\Column(type: 'string', length: 255)]
	private string $name;


	public function __construct(string $name)
	{
		$this->name = $name;
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getName(): string
	{
		return $this->name;
	}


	public function rename(string $name): void
	{
		$this->name = $name;
	}
}
