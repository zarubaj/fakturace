<?php

declare(strict_types=1);

namespace App\Model\Payment;

use App\Model\Account\User;
use App\Model\Company\BankAccount;
use App\Model\Company\Company;
use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Timestamps;
use Doctrine\ORM\Mapping as ORM;


/** Jeden importovaný výpis (dávka) – odkud transakce přišly, kolik bylo nových a duplicitních. */
#[ORM\Entity]
#[ORM\Table(name: 'bank_statement_import')]
#[ORM\Index(columns: ['company_id', 'created_at'])]
class BankStatementImport implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: Company::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Company $company;

	#[ORM\ManyToOne(targetEntity: BankAccount::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private BankAccount $bankAccount;

	/** kód formátu parseru (abo, …) */
	#[ORM\Column(type: 'string', length: 20)]
	private string $format;

	#[ORM\Column(type: 'string', length: 255)]
	private string $filename;

	#[ORM\Column(type: 'string', length: 64, options: ['fixed' => true])]
	private string $sha256;

	#[ORM\Column(type: 'string', length: 20, nullable: true)]
	private ?string $statementNumber;

	#[ORM\Column(type: 'date_immutable', nullable: true)]
	private ?\DateTimeImmutable $periodFrom;

	#[ORM\Column(type: 'date_immutable', nullable: true)]
	private ?\DateTimeImmutable $periodTo;

	#[ORM\Column(type: 'decimal', precision: 15, scale: 2, nullable: true)]
	private ?string $openingBalance;

	#[ORM\Column(type: 'decimal', precision: 15, scale: 2, nullable: true)]
	private ?string $closingBalance;

	#[ORM\Column(type: 'integer', options: ['unsigned' => true])]
	private int $transactionCount = 0;

	#[ORM\Column(type: 'integer', options: ['unsigned' => true])]
	private int $importedCount = 0;

	#[ORM\Column(type: 'integer', options: ['unsigned' => true])]
	private int $duplicateCount = 0;

	#[ORM\Column(type: 'integer', options: ['unsigned' => true])]
	private int $matchedCount = 0;

	#[ORM\ManyToOne(targetEntity: User::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?User $createdBy;


	public function __construct(
		BankAccount $bankAccount,
		string $format,
		string $filename,
		string $sha256,
		?string $statementNumber,
		?\DateTimeImmutable $periodFrom,
		?\DateTimeImmutable $periodTo,
		?string $openingBalance,
		?string $closingBalance,
		?User $createdBy,
	) {
		$this->company = $bankAccount->getCompany();
		$this->bankAccount = $bankAccount;
		$this->format = $format;
		$this->filename = mb_substr($filename, 0, 255);
		$this->sha256 = $sha256;
		$this->statementNumber = $statementNumber;
		$this->periodFrom = $periodFrom;
		$this->periodTo = $periodTo;
		$this->openingBalance = $openingBalance;
		$this->closingBalance = $closingBalance;
		$this->createdBy = $createdBy;
	}


	public function count(int $transactions, int $imported, int $duplicates): void
	{
		$this->transactionCount = $transactions;
		$this->importedCount = $imported;
		$this->duplicateCount = $duplicates;
	}


	public function setMatchedCount(int $matched): void
	{
		$this->matchedCount = $matched;
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getCompany(): Company
	{
		return $this->company;
	}


	public function getBankAccount(): BankAccount
	{
		return $this->bankAccount;
	}


	public function getFormat(): string
	{
		return $this->format;
	}


	public function getFilename(): string
	{
		return $this->filename;
	}


	public function getSha256(): string
	{
		return $this->sha256;
	}


	public function getStatementNumber(): ?string
	{
		return $this->statementNumber;
	}


	public function getPeriodFrom(): ?\DateTimeImmutable
	{
		return $this->periodFrom;
	}


	public function getPeriodTo(): ?\DateTimeImmutable
	{
		return $this->periodTo;
	}


	public function getOpeningBalance(): ?string
	{
		return $this->openingBalance;
	}


	public function getClosingBalance(): ?string
	{
		return $this->closingBalance;
	}


	public function getTransactionCount(): int
	{
		return $this->transactionCount;
	}


	public function getImportedCount(): int
	{
		return $this->importedCount;
	}


	public function getDuplicateCount(): int
	{
		return $this->duplicateCount;
	}


	public function getMatchedCount(): int
	{
		return $this->matchedCount;
	}


	public function getCreatedBy(): ?User
	{
		return $this->createdBy;
	}
}
