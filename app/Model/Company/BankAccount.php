<?php

declare(strict_types=1);

namespace App\Model\Company;

use App\Model\Shared\BankSnapshot;
use App\Model\Shared\DomainError;
use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Timestamps;
use Doctrine\ORM\Mapping as ORM;


#[ORM\Entity]
#[ORM\Table(name: 'bank_account')]
#[ORM\Index(columns: ['company_id', 'active'])]
class BankAccount implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: Company::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Company $company;

	#[ORM\Column(type: 'string', length: 255)]
	private string $name;

	#[ORM\Column(type: 'string', length: 3, options: ['fixed' => true])]
	private string $currency = 'CZK';

	/** bankovní účet, nebo pokladna (bez čísla účtu a kódu banky) */
	#[ORM\Column(type: 'enum', enumType: AccountType::class, options: ['values' => ['bank', 'cash'], 'default' => 'bank'])]
	private AccountType $type = AccountType::Bank;

	/** číslo účtu vč. předčíslí (např. 19-2000145399); pokladna null */
	#[ORM\Column(type: 'string', length: 20, nullable: true)]
	private ?string $accountNumber;

	#[ORM\Column(type: 'string', length: 4, nullable: true, options: ['fixed' => true])]
	private ?string $bankCode;

	#[ORM\Column(type: 'string', length: 34, nullable: true)]
	private ?string $iban = null;

	#[ORM\Column(type: 'string', length: 11, nullable: true)]
	private ?string $bic = null;

	#[ORM\Column(type: 'boolean')]
	private bool $isDefault = false;

	/** automatické párování plateb při importu výpisu */
	#[ORM\Column(type: 'boolean', options: ['default' => false])]
	private bool $pairingEnabled = false;

	#[ORM\Column(type: 'boolean')]
	private bool $active = true;

	#[ORM\Column(type: 'integer')]
	private int $sortOrder = 0;


	public function __construct(Company $company, BankAccountData $data)
	{
		$this->company = $company;
		$this->update($data);
	}


	public function update(BankAccountData $data): void
	{
		$this->name = $data->name;
		$this->currency = $data->currency;
		$this->type = $data->type;
		$cash = $data->type === AccountType::Cash;
		if (!$cash && ($data->accountNumber === null || $data->bankCode === null)) {
			throw new DomainError('bank_account.number_required');
		}
		$this->accountNumber = $cash ? null : $data->accountNumber;
		$this->bankCode = $cash ? null : $data->bankCode;
		$this->iban = $cash ? null : $data->iban;
		$this->bic = $cash ? null : $data->bic;
		$this->pairingEnabled = !$cash && $data->pairingEnabled;
		$this->isDefault = $data->isDefault;
		$this->active = $data->active;
		$this->sortOrder = $data->sortOrder;
	}


	public function getType(): AccountType
	{
		return $this->type;
	}


	public function isCash(): bool
	{
		return $this->type === AccountType::Cash;
	}


	public function unsetDefault(): void
	{
		$this->isDefault = false;
	}


	/** stejné číslo účtu (bez ohledu na úvodní nuly předčíslí a čísla) */
	public function hasNumber(string $prefix, string $number, ?string $bankCode): bool
	{
		if ($this->accountNumber === null) {
			return false;
		}
		[$ownPrefix, $ownNumber] = str_contains($this->accountNumber, '-') ? explode('-', $this->accountNumber, 2) : ['', $this->accountNumber];
		return ltrim($ownPrefix, '0') === ltrim($prefix, '0') && ltrim($ownNumber, '0') === ltrim($number, '0')
			&& ($bankCode === null || $bankCode === $this->bankCode);
	}


	public function toSnapshot(): BankSnapshot
	{
		return new BankSnapshot($this->accountNumber, $this->bankCode, $this->iban, $this->bic);
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getCompany(): Company
	{
		return $this->company;
	}


	public function getName(): string
	{
		return $this->name;
	}


	public function getCurrency(): string
	{
		return $this->currency;
	}


	public function getAccountNumber(): ?string
	{
		return $this->accountNumber;
	}


	public function getBankCode(): ?string
	{
		return $this->bankCode;
	}


	public function getIban(): ?string
	{
		return $this->iban;
	}


	public function getBic(): ?string
	{
		return $this->bic;
	}


	public function isDefault(): bool
	{
		return $this->isDefault;
	}


	public function isPairingEnabled(): bool
	{
		return $this->pairingEnabled;
	}


	public function isActive(): bool
	{
		return $this->active;
	}


	public function getSortOrder(): int
	{
		return $this->sortOrder;
	}
}
