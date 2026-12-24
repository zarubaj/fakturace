<?php

declare(strict_types=1);

namespace App\Model\Document;

use App\Model\Account\User;
use App\Model\File\StoredFile;
use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Timestamps;
use Doctrine\ORM\Mapping as ORM;


/** Příloha dokladu – scan / originál přijatého dokladu (PDF, JPG, PNG), původní ISDOC. Hlavní příloha = náhled. */
#[ORM\Entity]
#[ORM\Table(name: 'document_attachment')]
#[ORM\Index(columns: ['document_id', 'sort_order'])]
class DocumentAttachment implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: Document::class, inversedBy: 'attachments')]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Document $document;

	#[ORM\ManyToOne(targetEntity: StoredFile::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private StoredFile $file;

	#[ORM\Column(type: 'boolean', options: ['default' => false])]
	private bool $isPrimary;

	#[ORM\Column(type: 'integer', options: ['default' => 0])]
	private int $sortOrder;

	#[ORM\ManyToOne(targetEntity: User::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?User $createdBy;


	/** @internal Document::addAttachment */
	public function __construct(Document $document, StoredFile $file, bool $isPrimary, int $sortOrder, ?User $createdBy)
	{
		$this->document = $document;
		$this->file = $file;
		$this->isPrimary = $isPrimary;
		$this->sortOrder = $sortOrder;
		$this->createdBy = $createdBy;
	}


	/** @internal Document */
	public function setPrimary(bool $primary): void
	{
		$this->isPrimary = $primary;
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getDocument(): Document
	{
		return $this->document;
	}


	public function getFile(): StoredFile
	{
		return $this->file;
	}


	public function isPrimary(): bool
	{
		return $this->isPrimary;
	}


	public function getSortOrder(): int
	{
		return $this->sortOrder;
	}


	public function getCreatedBy(): ?User
	{
		return $this->createdBy;
	}
}
