<?php

declare(strict_types=1);

namespace App\Model\Mail;

use App\Model\Company\Company;
use Doctrine\ORM\Mapping as ORM;


/**
 * Otisk odeslaného e-mailu (SHA-256 SMTP účtu, adres, předmětu, těl a příloh) – stejná zpráva se v okně
 * (parametr mail.duplicateWindow) znovu neodešle. Záznam vzniká před odesláním a při selhání SMTP se maže.
 */
#[ORM\Entity]
#[ORM\Table(name: 'mail_fingerprint')]
#[ORM\Index(columns: ['company_id', 'fingerprint', 'sent_at'])]
#[ORM\Index(columns: ['sent_at'])]
class MailFingerprint
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;


	public function __construct(
		#[ORM\ManyToOne(targetEntity: Company::class)]
		#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
		private Company $company,
		#[ORM\Column(type: 'string', length: 64, options: ['fixed' => true])]
		private string $fingerprint,
		#[ORM\Column(type: 'datetime_immutable')]
		private \DateTimeImmutable $sentAt,
	) {
	}


	public function getFingerprint(): string
	{
		return $this->fingerprint;
	}


	public function getSentAt(): \DateTimeImmutable
	{
		return $this->sentAt;
	}
}
