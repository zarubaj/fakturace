<?php

declare(strict_types=1);

namespace App\Model\Mail;

use App\Model\Account\User;
use App\Model\Company\Company;
use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Timestamps;
use Doctrine\ORM\Mapping as ORM;


/**
 * Šablona e-mailu firmy pro jeden typ (předmět, HTML a textová verze se zástupnými symboly {{klíč}}).
 * Firma bez uloženého záznamu používá výchozí text (MailTemplateDefaults).
 */
#[ORM\Entity]
#[ORM\Table(name: 'mail_template')]
#[ORM\UniqueConstraint(columns: ['company_id', 'type'])]
class MailTemplate implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: Company::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Company $company;

	#[ORM\Column(type: 'enum', enumType: MailTemplateType::class, options: ['values' => ['invoice_issued', 'invoice_paid', 'payment_reminder', 'invoice_cancelled', 'proforma_issued', 'proforma_reminder', 'proforma_cancelled', 'invoice_from_proforma', 'correction_issued']])]
	private MailTemplateType $type;

	#[ORM\Column(type: 'string', length: 255)]
	private string $subject;

	/** velikost omezuje jen datový typ (LONGTEXT) */
	#[ORM\Column(type: 'text', length: 4294967295)]
	private string $bodyHtml;

	/** null = odvodit z HTML */
	#[ORM\Column(type: 'text', length: 4294967295, nullable: true)]
	private ?string $bodyText;

	#[ORM\Column(type: 'boolean', options: ['default' => true])]
	private bool $attachPdf = true;

	#[ORM\ManyToOne(targetEntity: User::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?User $updatedBy = null;


	public function __construct(Company $company, MailTemplateType $type, MailTemplateContent $content, ?User $user)
	{
		$this->company = $company;
		$this->type = $type;
		$this->update($content, $user);
	}


	public function update(MailTemplateContent $content, ?User $user): void
	{
		$this->subject = trim($content->subject);
		$this->bodyHtml = $content->bodyHtml;
		$this->bodyText = $content->bodyText === null || trim($content->bodyText) === '' ? null : $content->bodyText;
		$this->attachPdf = $content->attachPdf;
		$this->updatedBy = $user;
	}


	public function content(): MailTemplateContent
	{
		return new MailTemplateContent($this->subject, $this->bodyHtml, $this->bodyText, $this->attachPdf);
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getCompany(): Company
	{
		return $this->company;
	}


	public function getType(): MailTemplateType
	{
		return $this->type;
	}


	public function getSubject(): string
	{
		return $this->subject;
	}


	public function getBodyHtml(): string
	{
		return $this->bodyHtml;
	}


	public function getBodyText(): ?string
	{
		return $this->bodyText;
	}


	public function attachesPdf(): bool
	{
		return $this->attachPdf;
	}


	public function getUpdatedBy(): ?User
	{
		return $this->updatedBy;
	}
}
