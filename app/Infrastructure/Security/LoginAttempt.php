<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use Doctrine\ORM\Mapping as ORM;


/** Neúspěšný pokus o přihlášení (rate limit). */
#[ORM\Entity]
#[ORM\Table(name: 'login_attempt')]
#[ORM\Index(columns: ['email', 'attempted_at'])]
#[ORM\Index(columns: ['ip', 'attempted_at'])]
class LoginAttempt
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;


	public function __construct(
		#[ORM\Column(type: 'string', length: 255)]
		private string $email,
		#[ORM\Column(type: 'string', length: 45)]
		private string $ip,
		#[ORM\Column(type: 'datetime_immutable')]
		private \DateTimeImmutable $attemptedAt,
	) {
	}
}
