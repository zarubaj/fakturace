<?php

declare(strict_types=1);

namespace App\Model\DocumentImport;

use App\Model\Account\User;
use App\Model\Company\Company;
use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Timestamps;
use Doctrine\ORM\Mapping as ORM;


/** Jedna dávka importu dokladů (migrace z jiného systému) – formát, směr, soubory a počty výsledků. */
#[ORM\Entity]
#[ORM\Table(name: 'document_import')]
#[ORM\Index(columns: ['company_id', 'created_at'])]
class DocumentImport implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: Company::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Company $company;

	#[ORM\Column(type: 'enum', enumType: ImportDirection::class, options: ['values' => ['issued', 'received']])]
	private ImportDirection $direction;

	/** kód formátu parseru (isdoc, …); více formátů v jedné dávce = „mixed“ */
	#[ORM\Column(type: 'string', length: 20)]
	private string $format;

	/** nahrané soubory (jen pro historii, zkrácené) */
	#[ORM\Column(type: 'string', length: 255)]
	private string $filename;

	#[ORM\Column(type: 'integer', options: ['unsigned' => true])]
	private int $documentCount = 0;

	#[ORM\Column(type: 'integer', options: ['unsigned' => true])]
	private int $importedCount = 0;

	#[ORM\Column(type: 'integer', options: ['unsigned' => true])]
	private int $duplicateCount = 0;

	#[ORM\Column(type: 'integer', options: ['unsigned' => true])]
	private int $failedCount = 0;

	#[ORM\ManyToOne(targetEntity: User::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?User $createdBy;


	public function __construct(Company $company, ImportDirection $direction, string $format, string $filename, ?User $createdBy)
	{
		$this->company = $company;
		$this->direction = $direction;
		$this->format = $format;
		$this->filename = mb_substr($filename, 0, 255);
		$this->createdBy = $createdBy;
	}


	public function count(int $documents, int $imported, int $duplicates, int $failed): void
	{
		$this->documentCount = $documents;
		$this->importedCount = $imported;
		$this->duplicateCount = $duplicates;
		$this->failedCount = $failed;
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getCompany(): Company
	{
		return $this->company;
	}


	public function getDirection(): ImportDirection
	{
		return $this->direction;
	}


	public function getFormat(): string
	{
		return $this->format;
	}


	public function getFilename(): string
	{
		return $this->filename;
	}


	public function getDocumentCount(): int
	{
		return $this->documentCount;
	}


	public function getImportedCount(): int
	{
		return $this->importedCount;
	}


	public function getDuplicateCount(): int
	{
		return $this->duplicateCount;
	}


	public function getFailedCount(): int
	{
		return $this->failedCount;
	}


	public function getCreatedBy(): ?User
	{
		return $this->createdBy;
	}
}
