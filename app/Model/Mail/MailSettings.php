<?php

declare(strict_types=1);

namespace App\Model\Mail;

use App\Model\Company\Company;
use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Timestamps;
use Doctrine\ORM\Mapping as ORM;


/**
 * SMTP a odesílatel firmy (1:1). Heslo je uložené zašifrované klíčem aplikace (Application\Mail\SecretSealer),
 * nikdy se nevrací v DTO ani API. Bez záznamu nebo s enabled = false firma e-maily odesílat nemůže.
 */
#[ORM\Entity]
#[ORM\Table(name: 'mail_settings')]
class MailSettings implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\OneToOne(targetEntity: Company::class)]
	#[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
	private Company $company;

	#[ORM\Column(type: 'boolean', options: ['default' => false])]
	private bool $enabled = false;

	#[ORM\Column(type: 'string', length: 255)]
	private string $smtpHost = '';

	#[ORM\Column(type: 'smallint', options: ['unsigned' => true, 'default' => 587])]
	private int $smtpPort = 587;

	#[ORM\Column(type: 'enum', enumType: SmtpEncryption::class, options: ['values' => ['none', 'ssl', 'tls'], 'default' => 'tls'])]
	private SmtpEncryption $smtpEncryption = SmtpEncryption::Tls;

	#[ORM\Column(type: 'string', length: 255, nullable: true)]
	private ?string $smtpUsername = null;

	/** zašifrované heslo (SecretSealer), null = bez hesla */
	#[ORM\Column(type: 'text', nullable: true)]
	private ?string $smtpPasswordEncrypted = null;

	#[ORM\Column(type: 'string', length: 255)]
	private string $fromEmail = '';

	#[ORM\Column(type: 'string', length: 255)]
	private string $fromName = '';

	#[ORM\Column(type: 'string', length: 255, nullable: true)]
	private ?string $replyTo = null;

	/** skrytá kopie každého e-mailu na adresu odesílatele */
	#[ORM\Column(type: 'boolean', options: ['default' => false])]
	private bool $bccSelf = false;

	#[ORM\Column(type: 'datetime_immutable', nullable: true)]
	private ?\DateTimeImmutable $lastTestAt = null;

	#[ORM\Column(type: 'boolean', nullable: true)]
	private ?bool $lastTestOk = null;

	#[ORM\Column(type: 'text', nullable: true)]
	private ?string $lastTestError = null;


	public function __construct(Company $company, MailSettingsData $data)
	{
		$this->company = $company;
		$this->update($data);
	}


	public function update(MailSettingsData $data): void
	{
		$this->enabled = $data->enabled;
		$this->smtpHost = trim($data->smtpHost);
		$this->smtpPort = $data->smtpPort;
		$this->smtpEncryption = $data->smtpEncryption;
		$this->smtpUsername = $data->smtpUsername === '' ? null : $data->smtpUsername;
		if ($data->clearPassword) {
			$this->smtpPasswordEncrypted = null;
		} elseif ($data->sealedPassword !== null) {
			$this->smtpPasswordEncrypted = $data->sealedPassword;
		}
		$this->fromEmail = trim($data->fromEmail);
		$this->fromName = trim($data->fromName);
		$this->replyTo = $data->replyTo === '' ? null : $data->replyTo;
		$this->bccSelf = $data->bccSelf;
	}


	public function recordTest(\DateTimeImmutable $at, ?string $error): void
	{
		$this->lastTestAt = $at;
		$this->lastTestOk = $error === null;
		$this->lastTestError = $error === null ? null : mb_substr($error, 0, 2000);
	}


	/** lze odesílat: zapnuto, server i odesílatel vyplněný */
	public function isUsable(): bool
	{
		return $this->enabled && $this->smtpHost !== '' && $this->fromEmail !== '';
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getCompany(): Company
	{
		return $this->company;
	}


	public function isEnabled(): bool
	{
		return $this->enabled;
	}


	public function getSmtpHost(): string
	{
		return $this->smtpHost;
	}


	public function getSmtpPort(): int
	{
		return $this->smtpPort;
	}


	public function getSmtpEncryption(): SmtpEncryption
	{
		return $this->smtpEncryption;
	}


	public function getSmtpUsername(): ?string
	{
		return $this->smtpUsername;
	}


	public function getSmtpPasswordEncrypted(): ?string
	{
		return $this->smtpPasswordEncrypted;
	}


	public function hasPassword(): bool
	{
		return $this->smtpPasswordEncrypted !== null;
	}


	public function getFromEmail(): string
	{
		return $this->fromEmail;
	}


	public function getFromName(): string
	{
		return $this->fromName;
	}


	public function getReplyTo(): ?string
	{
		return $this->replyTo;
	}


	public function isBccSelf(): bool
	{
		return $this->bccSelf;
	}


	public function getLastTestAt(): ?\DateTimeImmutable
	{
		return $this->lastTestAt;
	}


	public function getLastTestOk(): ?bool
	{
		return $this->lastTestOk;
	}


	public function getLastTestError(): ?string
	{
		return $this->lastTestError;
	}
}
