<?php

declare(strict_types=1);

namespace App\Model\Contact;

use App\Model\Account\Account;
use App\Model\Shared\Address;
use App\Model\Shared\HasTimestamps;
use App\Model\Shared\PartySnapshot;
use App\Model\Shared\Timestamps;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;


/** Odběratel – sdílený všemi firmami účtu. */
#[ORM\Entity]
#[ORM\Table(name: 'contact')]
#[ORM\Index(columns: ['account_id', 'name'])]
#[ORM\Index(columns: ['account_id', 'ico'])]
class Contact implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: Account::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Account $account;

	#[ORM\Column(type: 'string', length: 255)]
	private string $name;

	#[ORM\Column(type: 'string', length: 8, nullable: true)]
	private ?string $ico;

	#[ORM\Column(type: 'string', length: 14, nullable: true)]
	private ?string $dic;

	#[ORM\Embedded(class: Address::class, columnPrefix: false)]
	private Address $address;

	#[ORM\Column(type: 'string', length: 255, nullable: true)]
	private ?string $email;

	/**
	 * fakturační e-maily (příjemci dokladů); prázdné = používá se $email
	 * @var list<string>
	 */
	#[ORM\Column(type: 'json')]
	private array $billingEmails = [];

	#[ORM\Column(type: 'string', length: 50, nullable: true)]
	private ?string $phone;

	#[ORM\Column(type: 'integer', nullable: true)]
	private ?int $defaultDueDays;

	#[ORM\Column(type: 'text')]
	private string $note;

	#[ORM\Column(type: 'boolean')]
	private bool $active = true;

	/** plátce DPH (ARES, Registr plátců DPH nebo ručně); null = neznámo */
	#[ORM\Column(type: 'boolean', nullable: true)]
	private ?bool $vatPayer = null;

	/** nespolehlivý plátce podle Registru plátců DPH (§ 106a); null = neověřeno */
	#[ORM\Column(type: 'boolean', nullable: true)]
	private ?bool $vatUnreliable = null;

	#[ORM\Column(type: 'datetime_immutable', nullable: true)]
	private ?\DateTimeImmutable $vatCheckedAt = null;

	/** @var Collection<int, ContactBankAccount> */
	#[ORM\OneToMany(targetEntity: ContactBankAccount::class, mappedBy: 'contact', cascade: ['persist'], orphanRemoval: true)]
	#[ORM\OrderBy(['isDefault' => 'DESC', 'id' => 'ASC'])]
	private Collection $bankAccounts;


	public function __construct(Account $account, ContactData $data)
	{
		$this->account = $account;
		$this->bankAccounts = new ArrayCollection;
		$this->update($data);
	}


	public function update(ContactData $data): void
	{
		$this->name = $data->name;
		$this->ico = $data->ico;
		$this->dic = $data->dic;
		$this->address = $data->address;
		$this->email = $data->email;
		$this->billingEmails = array_values(array_unique($data->billingEmails));
		$this->phone = $data->phone;
		$this->defaultDueDays = $data->defaultDueDays;
		$this->note = $data->note;
		if ($data->vatPayer !== null) {
			$this->vatPayer = $data->vatPayer;
		}
		if ($data->bankAccounts !== null) {
			$this->replaceBankAccounts($data->bankAccounts);
		}
	}


	/**
	 * Nahradí bankovní účty (duplicity vynechá); výchozí je jeden – první označený, jinak první.
	 * @param list<ContactBankAccountData> $accounts
	 */
	public function replaceBankAccounts(array $accounts): void
	{
		$new = [];
		foreach ($accounts as $data) {
			$account = new ContactBankAccount($this, $data);
			foreach ($new as $existing) {
				if ($existing->matches($account->getAccountNumber(), $account->getBankCode(), $account->getIban())) {
					continue 2; // duplicita
				}
			}
			$new[] = $account;
		}
		foreach ($this->bankAccounts->toArray() as $current) {
			$this->bankAccounts->removeElement($current);
		}
		foreach ($new as $account) {
			$this->bankAccounts->add($account);
		}
		$this->normalizeDefaultAccount();
	}


	/**
	 * Uloží protiúčet ke kontaktu, pokud ho ještě nemá (učení z párování).
	 * @return bool true = účet přidán
	 */
	public function learnBankAccount(?string $accountNumber, ?string $bankCode): bool
	{
		if ($accountNumber === null || $bankCode === null || $this->findBankAccount($accountNumber, $bankCode) !== null) {
			return false;
		}
		$this->bankAccounts->add(new ContactBankAccount($this, new ContactBankAccountData($accountNumber, $bankCode, isDefault: $this->bankAccounts->isEmpty())));
		return true;
	}


	public function findBankAccount(?string $accountNumber, ?string $bankCode, ?string $iban = null): ?ContactBankAccount
	{
		foreach ($this->bankAccounts as $account) {
			if ($account->matches($accountNumber, $bankCode, $iban)) {
				return $account;
			}
		}
		return null;
	}


	/** @return list<ContactBankAccount> výchozí první */
	public function getBankAccounts(): array
	{
		$accounts = $this->bankAccounts->getValues();
		usort($accounts, static fn(ContactBankAccount $a, ContactBankAccount $b): int => $b->isDefault() <=> $a->isDefault());
		return $accounts;
	}


	public function getDefaultBankAccount(): ?ContactBankAccount
	{
		return $this->getBankAccounts()[0] ?? null;
	}


	private function normalizeDefaultAccount(): void
	{
		$default = null;
		foreach ($this->bankAccounts as $account) {
			if ($account->isDefault() && $default === null) {
				$default = $account;
			} else {
				$account->setDefault(false);
			}
		}
		($default ?? $this->bankAccounts->first() ?: null)?->setDefault(true);
	}


	public function deactivate(): void
	{
		$this->active = false;
	}


	public function activate(): void
	{
		$this->active = true;
	}


	public function toSnapshot(): PartySnapshot
	{
		return new PartySnapshot(
			$this->name,
			$this->ico,
			$this->dic,
			$this->address->street,
			$this->address->city,
			$this->address->zip,
			$this->address->country,
			$this->email,
		);
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getAccount(): Account
	{
		return $this->account;
	}


	public function getName(): string
	{
		return $this->name;
	}


	public function getIco(): ?string
	{
		return $this->ico;
	}


	/** výsledek ověření v Registru plátců DPH */
	public function applyVatRegistryCheck(bool $payer, bool $unreliable, \DateTimeImmutable $checkedAt): void
	{
		$this->vatPayer = $payer;
		$this->vatUnreliable = $unreliable;
		$this->vatCheckedAt = $checkedAt;
	}


	public function isVatPayer(): ?bool
	{
		return $this->vatPayer;
	}


	public function isVatUnreliable(): ?bool
	{
		return $this->vatUnreliable;
	}


	public function getVatCheckedAt(): ?\DateTimeImmutable
	{
		return $this->vatCheckedAt;
	}


	public function getDic(): ?string
	{
		return $this->dic;
	}


	public function getAddress(): Address
	{
		return $this->address;
	}


	public function getEmail(): ?string
	{
		return $this->email;
	}


	/** @return list<string> */
	public function getBillingEmails(): array
	{
		return $this->billingEmails;
	}


	/**
	 * Příjemci dokladů: fakturační e-maily, jinak e-mail kontaktu.
	 * @return list<string>
	 */
	public function recipientEmails(): array
	{
		if ($this->billingEmails !== []) {
			return $this->billingEmails;
		}
		return $this->email === null || $this->email === '' ? [] : [$this->email];
	}


	public function getPhone(): ?string
	{
		return $this->phone;
	}


	public function getDefaultDueDays(): ?int
	{
		return $this->defaultDueDays;
	}


	public function getNote(): string
	{
		return $this->note;
	}


	public function isActive(): bool
	{
		return $this->active;
	}
}
