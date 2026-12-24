<?php

declare(strict_types=1);

namespace App\Model\Mail;

use App\Model\Account\User;
use App\Model\Audit\AuditChannel;
use App\Model\Document\Document;
use App\Model\File\StoredFile;
use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Timestamps;
use Doctrine\ORM\Mapping as ORM;


/**
 * Záznam odeslání dokladu: e-mail (úspěšný i neúspěšný, s otiskem obsahu), ruční označení nebo import.
 * Nemění se; úspěšný záznam zamkne doklad (Document::markSent).
 */
#[ORM\Entity]
#[ORM\Table(name: 'document_delivery')]
#[ORM\Index(columns: ['document_id', 'sent_at'])]
class DocumentDelivery implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: Document::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Document $document;

	#[ORM\Column(type: 'enum', enumType: DeliveryMethod::class, options: ['values' => ['email', 'manual', 'import']])]
	private DeliveryMethod $method;

	#[ORM\Column(type: 'enum', enumType: DeliveryStatus::class, options: ['values' => ['sent', 'failed']])]
	private DeliveryStatus $status;

	#[ORM\Column(type: 'enum', enumType: MailTemplateType::class, nullable: true, options: ['values' => ['invoice_issued', 'invoice_paid', 'payment_reminder', 'invoice_cancelled', 'proforma_issued', 'proforma_reminder', 'proforma_cancelled', 'invoice_from_proforma', 'correction_issued']])]
	private ?MailTemplateType $templateType;

	/** @var list<string> */
	#[ORM\Column(type: 'json')]
	private array $recipients;

	/** @var list<string> */
	#[ORM\Column(type: 'json')]
	private array $cc;

	/** @var list<string> */
	#[ORM\Column(type: 'json')]
	private array $bcc;

	#[ORM\Column(type: 'string', length: 255, nullable: true)]
	private ?string $subject;

	#[ORM\Column(type: 'text', length: 4294967295, nullable: true)]
	private ?string $bodyHtml;

	#[ORM\Column(type: 'text', length: 4294967295, nullable: true)]
	private ?string $bodyText;

	#[ORM\ManyToOne(targetEntity: StoredFile::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?StoredFile $attachment;

	#[ORM\Column(type: 'string', length: 255, nullable: true)]
	private ?string $messageId;

	#[ORM\Column(type: 'text', nullable: true)]
	private ?string $error;

	#[ORM\Column(type: 'string', length: 255, nullable: true)]
	private ?string $note;

	#[ORM\Column(type: 'datetime_immutable')]
	private \DateTimeImmutable $sentAt;

	#[ORM\ManyToOne(targetEntity: User::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?User $createdBy;

	#[ORM\Column(type: 'enum', enumType: AuditChannel::class, options: ['values' => ['web', 'api', 'mcp', 'cli']])]
	private AuditChannel $channel;


	/**
	 * @param list<string> $recipients
	 * @param list<string> $cc
	 * @param list<string> $bcc
	 */
	private function __construct(
		Document $document,
		DeliveryMethod $method,
		DeliveryStatus $status,
		\DateTimeImmutable $sentAt,
		?User $createdBy,
		AuditChannel $channel,
		?MailTemplateType $templateType = null,
		array $recipients = [],
		array $cc = [],
		array $bcc = [],
		?string $subject = null,
		?string $bodyHtml = null,
		?string $bodyText = null,
		?StoredFile $attachment = null,
		?string $messageId = null,
		?string $error = null,
		?string $note = null,
	) {
		$this->document = $document;
		$this->method = $method;
		$this->status = $status;
		$this->sentAt = $sentAt;
		$this->createdBy = $createdBy;
		$this->channel = $channel;
		$this->templateType = $templateType;
		$this->recipients = $recipients;
		$this->cc = $cc;
		$this->bcc = $bcc;
		$this->subject = $subject;
		$this->bodyHtml = $bodyHtml;
		$this->bodyText = $bodyText;
		$this->attachment = $attachment;
		$this->messageId = $messageId;
		$this->error = $error === null ? null : mb_substr($error, 0, 5000);
		$this->note = $note === null ? null : mb_substr($note, 0, 255);
	}


	/**
	 * @param list<string> $recipients
	 * @param list<string> $cc
	 * @param list<string> $bcc
	 */
	public static function email(
		Document $document,
		MailTemplateType $templateType,
		array $recipients,
		array $cc,
		array $bcc,
		string $subject,
		string $bodyHtml,
		string $bodyText,
		?StoredFile $attachment,
		?string $messageId,
		?string $error,
		\DateTimeImmutable $now,
		?User $user,
		AuditChannel $channel,
	): self {
		return new self(
			$document, DeliveryMethod::Email, $error === null ? DeliveryStatus::Sent : DeliveryStatus::Failed, $now, $user, $channel,
			$templateType, $recipients, $cc, $bcc, $subject, $bodyHtml, $bodyText, $attachment, $messageId, $error,
		);
	}


	public static function manual(Document $document, \DateTimeImmutable $sentAt, ?string $note, ?User $user, AuditChannel $channel): self
	{
		return new self($document, DeliveryMethod::Manual, DeliveryStatus::Sent, $sentAt, $user, $channel, note: $note);
	}


	public static function import(Document $document, \DateTimeImmutable $now, ?string $note, ?User $user, AuditChannel $channel): self
	{
		return new self($document, DeliveryMethod::Import, DeliveryStatus::Sent, $now, $user, $channel, note: $note);
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getDocument(): Document
	{
		return $this->document;
	}


	public function getMethod(): DeliveryMethod
	{
		return $this->method;
	}


	public function getStatus(): DeliveryStatus
	{
		return $this->status;
	}


	public function getTemplateType(): ?MailTemplateType
	{
		return $this->templateType;
	}


	/** @return list<string> */
	public function getRecipients(): array
	{
		return $this->recipients;
	}


	/** @return list<string> */
	public function getCc(): array
	{
		return $this->cc;
	}


	/** @return list<string> */
	public function getBcc(): array
	{
		return $this->bcc;
	}


	public function getSubject(): ?string
	{
		return $this->subject;
	}


	public function getBodyHtml(): ?string
	{
		return $this->bodyHtml;
	}


	public function getBodyText(): ?string
	{
		return $this->bodyText;
	}


	public function getAttachment(): ?StoredFile
	{
		return $this->attachment;
	}


	public function getMessageId(): ?string
	{
		return $this->messageId;
	}


	public function getError(): ?string
	{
		return $this->error;
	}


	public function getNote(): ?string
	{
		return $this->note;
	}


	public function getSentAt(): \DateTimeImmutable
	{
		return $this->sentAt;
	}


	public function getCreatedBy(): ?User
	{
		return $this->createdBy;
	}


	public function getChannel(): AuditChannel
	{
		return $this->channel;
	}
}
