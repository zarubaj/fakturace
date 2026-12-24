<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use Doctrine\ORM\Mapping as ORM;


/** Založený účet z veřejné registrace (rate limit na IP). */
#[ORM\Entity]
#[ORM\Table(name: 'registration_attempt')]
#[ORM\Index(columns: ['ip', 'attempted_at'])]
class RegistrationAttempt
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;


	public function __construct(
		#[ORM\Column(type: 'string', length: 45)]
		private string $ip,
		#[ORM\Column(type: 'datetime_immutable')]
		private \DateTimeImmutable $attemptedAt,
	) {
	}
}
