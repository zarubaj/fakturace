<?php

declare(strict_types=1);

namespace App\Model\Contact;

use App\Model\Bank\AccountNumber;
use App\Model\Shared\DomainError;
use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Timestamps;
use Doctrine\ORM\Mapping as ORM;


/**
 * Bankovní účet kontaktu (dodavatele i odběratele): kandidáti párování podle protiúčtu pohybu a příkaz / QR platba
 * přijatého dokladu (výchozí účet). Tuzemský účet (číslo + kód banky) nebo jen IBAN (zahraniční).
 */
#[ORM\Entity]
#[ORM\Table(name: 'contact_bank_account')]
#[ORM\Index(columns: ['account_number', 'bank_code'])]
#[ORM\Index(columns: ['iban'])]
class ContactBankAccount implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: Contact::class, inversedBy: 'bankAccounts')]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Contact $contact;

	/** normalizované „předčíslí-číslo“ bez úvodních nul (AccountNumber::account()) */
	#[ORM\Column(type: 'string', length: 40, nullable: true)]
	private ?string $accountNumber;

	#[ORM\Column(type: 'string', length: 4, nullable: true, options: ['fixed' => true])]
	private ?string $bankCode;

	#[ORM\Column(type: 'string', length: 34, nullable: true)]
	private ?string $iban;

	#[ORM\Column(type: 'string', length: 11, nullable: true)]
	private ?string $bic;

	#[ORM\Column(type: 'boolean', options: ['default' => false])]
	private bool $isDefault;

	#[ORM\Column(type: 'string', length: 255, options: ['default' => ''])]
	private string $note;


	/** @throws DomainError chybí číslo účtu s kódem banky i IBAN */
	public function __construct(Contact $contact, ContactBankAccountData $data)
	{
		$number = $data->accountNumber === null ? null : AccountNumber::parse($data->accountNumber)?->account();
		$iban = $data->iban === null || trim($data->iban) === '' ? null : strtoupper(str_replace(' ', '', $data->iban));
		if (($number === null || $data->bankCode === null) && $iban === null) {
			throw new DomainError('contact.bank_account_incomplete');
		}
		$this->contact = $contact;
		$this->accountNumber = $number;
		$this->bankCode = $number !== null ? $data->bankCode : null;
		$this->iban = $iban;
		$this->bic = $data->bic === null || trim($data->bic) === '' ? null : strtoupper(trim($data->bic));
		$this->isDefault = $data->isDefault;
		$this->note = mb_substr($data->note, 0, 255);
	}


	/** shoda s protiúčtem pohybu (číslo + kód banky), nebo IBAN */
	public function matches(?string $accountNumber, ?string $bankCode, ?string $iban = null): bool
	{
		if ($iban !== null && $this->iban !== null && strtoupper(str_replace(' ', '', $iban)) === $this->iban) {
			return true;
		}
		return $this->accountNumber !== null && $accountNumber !== null && $this->accountNumber === AccountNumber::parse($accountNumber)?->account() && $this->bankCode === $bankCode;
	}


	/** @internal Contact – výchozí účet je jen jeden */
	public function setDefault(bool $default): void
	{
		$this->isDefault = $default;
	}


	public function toData(): ContactBankAccountData
	{
		return new ContactBankAccountData($this->accountNumber, $this->bankCode, $this->iban, $this->bic, $this->isDefault, $this->note);
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getContact(): Contact
	{
		return $this->contact;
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


	public function getNote(): string
	{
		return $this->note;
	}


	/** „670100-2212345678/6210“, jinak IBAN */
	public function formatted(): string
	{
		return $this->accountNumber !== null ? $this->accountNumber . '/' . $this->bankCode : (string) $this->iban;
	}
}
