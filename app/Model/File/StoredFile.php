<?php

declare(strict_types=1);

namespace App\Model\File;

use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Timestamps;
use Doctrine\ORM\Mapping as ORM;


/** Metadata souboru ve var/storage/<account_id>/<company_id>/ (obsah na disku přes FileStorage). */
#[ORM\Entity]
#[ORM\Table(name: 'stored_file')]
#[ORM\Index(columns: ['account_id', 'company_id'])]
class StoredFile implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $accountId;

	#[ORM\Column(type: 'bigint', nullable: true, options: ['unsigned' => true])]
	private ?int $companyId;

	#[ORM\Column(type: 'enum', enumType: FileKind::class, options: ['values' => ['invoice_pdf', 'logo', 'attachment', 'import_source']])]
	private FileKind $kind;

	/** relativně k úložišti */
	#[ORM\Column(type: 'string', length: 255)]
	private string $path;

	#[ORM\Column(type: 'string', length: 255)]
	private string $filename;

	#[ORM\Column(type: 'string', length: 100)]
	private string $mime;

	#[ORM\Column(type: 'integer', options: ['unsigned' => true])]
	private int $size;

	#[ORM\Column(type: 'string', length: 64, options: ['fixed' => true])]
	private string $sha256;


	public function __construct(int $accountId, ?int $companyId, FileKind $kind, string $path, string $filename, string $mime, string $content)
	{
		$this->accountId = $accountId;
		$this->companyId = $companyId;
		$this->kind = $kind;
		$this->path = $path;
		$this->filename = $filename;
		$this->mime = $mime;
		$this->size = strlen($content);
		$this->sha256 = hash('sha256', $content);
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getAccountId(): int
	{
		return $this->accountId;
	}


	public function getCompanyId(): ?int
	{
		return $this->companyId;
	}


	public function getKind(): FileKind
	{
		return $this->kind;
	}


	public function getPath(): string
	{
		return $this->path;
	}


	public function getFilename(): string
	{
		return $this->filename;
	}


	public function getMime(): string
	{
		return $this->mime;
	}


	public function getSize(): int
	{
		return $this->size;
	}


	public function getSha256(): string
	{
		return $this->sha256;
	}
}
