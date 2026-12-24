<?php

declare(strict_types=1);

namespace App\Model\Company;

use App\Model\Account\Account;
use App\Model\Finance\CategoryDirection;
use App\Model\Finance\FinanceCategory;
use App\Model\File\FileKind;
use App\Model\File\StoredFile;
use App\Model\Shared\Address;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;
use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Timestamps;
use App\Model\Account\User;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;


/** Firma (dodavatelský profil) účtu – vlastní číselné řady, doklady, účty a nastavení. */
#[ORM\Entity]
#[ORM\Table(name: 'company')]
#[ORM\Index(columns: ['account_id'])]
class Company implements HasTimestamps
{
	use Timestamps;

	public const string DefaultRegistryText = 'Fyzická osoba zapsaná v živnostenském rejstříku';

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: Account::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Account $account;

	#[ORM\Column(type: 'string', length: 255)]
	private string $name;

	#[ORM\Column(type: 'enum', enumType: LegalForm::class, options: ['values' => ['individual', 'legal_entity']])]
	private LegalForm $legalForm;

	#[ORM\Column(type: 'string', length: 8, nullable: true, options: ['fixed' => true])]
	private ?string $ico;

	#[ORM\Column(type: 'string', length: 12, nullable: true)]
	private ?string $dic;

	#[ORM\Embedded(class: Address::class, columnPrefix: false)]
	private Address $address;

	#[ORM\Column(type: 'text')]
	private string $registryText = self::DefaultRegistryText;

	#[ORM\Column(type: 'string', length: 255, nullable: true)]
	private ?string $email = null;

	#[ORM\Column(type: 'string', length: 50, nullable: true)]
	private ?string $phone = null;

	#[ORM\Column(type: 'string', length: 255, nullable: true)]
	private ?string $web = null;

	/** @var Collection<int, VatRegistration> intervaly registrace k DPH (nepřekrývají se) */
	#[ORM\OneToMany(targetEntity: VatRegistration::class, mappedBy: 'company', cascade: ['persist'], orphanRemoval: true)]
	#[ORM\OrderBy(['validFrom' => 'ASC'])]
	private Collection $vatRegistrations;

	#[ORM\Column(type: 'integer', options: ['default' => 14])]
	private int $defaultDueDays = 14;

	#[ORM\Column(type: 'string', length: 3, options: ['fixed' => true, 'default' => 'CZK'])]
	private string $defaultCurrency = 'CZK';

	#[ORM\Column(type: 'text')]
	private string $defaultNoteBefore = '';

	#[ORM\Column(type: 'text')]
	private string $defaultNoteFooter = '';

	/** logo do hlavičky PDF (StoredFile druhu logo); soubory se nemažou – doklady si nesou svůj snapshot */
	#[ORM\ManyToOne(targetEntity: StoredFile::class)]
	#[ORM\JoinColumn(name: 'logo_file_id', nullable: true, onDelete: 'SET NULL')]
	private ?StoredFile $logo = null;

	#[ORM\Column(type: 'enum', enumType: LogoSize::class, options: ['values' => ['small', 'medium', 'large'], 'default' => 'large'])]
	private LogoSize $logoSize = LogoSize::Large;

	/** automatické párování plateb kartou bez VS (přesná částka, ±1 den) */
	#[ORM\Column(type: 'boolean', options: ['default' => true])]
	private bool $bankCardAutoMatch = true;

	/** po úplné úhradě výzvy k úhradě automaticky vystavit fakturu */
	#[ORM\Column(type: 'boolean', options: ['default' => true])]
	private bool $proformaAutoInvoice = true;

	/** fakturu vystavenou automaticky po úhradě výzvy hned odeslat e-mailem */
	#[ORM\Column(type: 'boolean', options: ['default' => false])]
	private bool $proformaAutoSendInvoice = false;

	/** výchozí kategorie vydaných faktur (příjem) */
	#[ORM\ManyToOne(targetEntity: FinanceCategory::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?FinanceCategory $defaultIncomeCategory = null;

	/** výchozí kategorie účtenek a přijatých dokladů (výdaj) */
	#[ORM\ManyToOne(targetEntity: FinanceCategory::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?FinanceCategory $defaultExpenseCategory = null;


	public function __construct(Account $account, string $name, LegalForm $legalForm, ?string $ico, Address $address)
	{
		$this->account = $account;
		$this->name = $name;
		$this->legalForm = $legalForm;
		$this->ico = $ico;
		$this->dic = null;
		$this->address = $address;
		$this->vatRegistrations = new ArrayCollection;
	}


	public function update(CompanyData $data): void
	{
		if ($data->defaultDueDays < 0 || $data->defaultDueDays > 365) {
			throw new DomainError('company.due_days_range');
		}
		$this->name = $data->name;
		$this->legalForm = $data->legalForm;
		$this->ico = $data->ico;
		$this->dic = $data->dic;
		$this->address = $data->address;
		$this->registryText = $data->registryText;
		$this->email = $data->email;
		$this->phone = $data->phone;
		$this->web = $data->web;
		$this->defaultDueDays = $data->defaultDueDays;
		$this->defaultNoteBefore = $data->defaultNoteBefore;
		$this->defaultNoteFooter = $data->defaultNoteFooter;
	}


	public function setLogo(?StoredFile $file): void
	{
		if ($file !== null && ($file->getKind() !== FileKind::Logo || $file->getCompanyId() !== $this->id)) {
			throw new \LogicException('Logo musí být soubor druhu logo této firmy.');
		}
		$this->logo = $file;
	}


	public function setLogoSize(LogoSize $size): void
	{
		$this->logoSize = $size;
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getAccount(): Account
	{
		return $this->account;
	}


	public function getAccountId(): int
	{
		return $this->account->getId();
	}


	public function getName(): string
	{
		return $this->name;
	}


	public function getLegalForm(): LegalForm
	{
		return $this->legalForm;
	}


	public function getIco(): ?string
	{
		return $this->ico;
	}


	public function getDic(): ?string
	{
		return $this->dic;
	}


	public function getAddress(): Address
	{
		return $this->address;
	}


	public function getRegistryText(): string
	{
		return $this->registryText;
	}


	public function getEmail(): ?string
	{
		return $this->email;
	}


	public function getPhone(): ?string
	{
		return $this->phone;
	}


	public function getWeb(): ?string
	{
		return $this->web;
	}


	// ---------------------------------------------------------------- registrace k DPH

	/** Stav vůči DPH k danému dni – jediné místo, které ho určuje (rozhodný den dokladu = DUZP). */
	public function vatStatusAt(\DateTimeImmutable $day): VatStatus
	{
		return $this->vatRegistrationAt($day)?->getStatus() ?? VatStatus::None;
	}


	public function vatRegistrationAt(\DateTimeImmutable $day): ?VatRegistration
	{
		foreach ($this->vatRegistrations as $registration) {
			if ($registration->covers($day)) {
				return $registration;
			}
		}
		return null;
	}


	/** @return list<VatRegistration> od nejstarší */
	public function getVatRegistrations(): array
	{
		$list = $this->vatRegistrations->getValues();
		usort($list, static fn(VatRegistration $a, VatRegistration $b): int => $a->getValidFrom() <=> $b->getValidFrom());
		return $list;
	}


	/** @throws NotFound registrace neexistuje nebo patří jiné firmě */
	public function getVatRegistration(int $id): VatRegistration
	{
		foreach ($this->vatRegistrations as $registration) {
			if ($registration->getId() === $id) {
				return $registration;
			}
		}
		throw NotFound::entity('vat_registration', $id);
	}


	/**
	 * Nový interval. Je-li nový interval trvající (bez konce), trvající interval, který začal dřív, se automaticky
	 * ukončí dnem před jeho začátkem (identifikovaná osoba → plátce, změna zdaňovacího období nebo DIČ k 1. 1.);
	 * jiný překryv – i ohraničený interval uvnitř trvajícího – je chyba.
	 * @return array{VatRegistration, list<VatRegistration>} nový interval a automaticky ukončené intervaly
	 * @throws DomainError vat_registration.*
	 */
	public function addVatRegistration(VatRegistrationData $data, ?User $createdBy, \DateTimeImmutable $today): array
	{
		$registration = new VatRegistration($this, $data, $createdBy);
		$from = $registration->getValidFrom();
		$ended = [];
		foreach ($this->vatRegistrations as $other) {
			if ($registration->getValidTo() === null && $other->getValidTo() === null && $other->getValidFrom() < $from) {
				$other->end($from->modify('-1 day'));
				$ended[] = $other;
			}
		}
		$this->assertNoOverlap($registration);
		$this->vatRegistrations->add($registration);
		$this->syncDic($today);
		return [$registration, $ended];
	}


	/** @throws DomainError vat_registration.* */
	public function updateVatRegistration(VatRegistration $registration, VatRegistrationData $data, \DateTimeImmutable $today): void
	{
		$this->assertOwns($registration);
		$registration->apply($data);
		$this->assertNoOverlap($registration);
		$this->syncDic($today);
	}


	/** Ukončení registrace (zrušení k datu – poslední den plátcovství), null = znovu trvá. */
	public function endVatRegistration(VatRegistration $registration, ?\DateTimeImmutable $validTo, \DateTimeImmutable $today): void
	{
		$this->assertOwns($registration);
		$registration->end($validTo);
		$this->assertNoOverlap($registration);
		$this->syncDic($today);
	}


	public function removeVatRegistration(VatRegistration $registration, \DateTimeImmutable $today): void
	{
		$this->assertOwns($registration);
		$this->vatRegistrations->removeElement($registration);
		$this->syncDic($today);
	}


	private function assertOwns(VatRegistration $registration): void
	{
		if ($registration->getCompany() !== $this || !$this->vatRegistrations->contains($registration)) {
			throw new DomainError('common.tenant_mismatch');
		}
	}


	private function assertNoOverlap(VatRegistration $registration): void
	{
		foreach ($this->vatRegistrations as $other) {
			if ($other !== $registration && $other->overlaps($registration->getValidFrom(), $registration->getValidTo())) {
				throw new DomainError('vat_registration.overlap', [
					'from' => $other->getValidFrom()->format('j. n. Y'),
					'to' => $other->getValidTo()?->format('j. n. Y') ?? '…',
				]);
			}
		}
	}


	/** company.dic = DIČ registrace platné dnes (jinak poslední zadané, pokud firma DIČ nemá) */
	private function syncDic(\DateTimeImmutable $today): void
	{
		$current = $this->vatRegistrationAt($today);
		if ($current !== null) {
			$this->dic = $current->getDic();
			return;
		}
		$all = $this->getVatRegistrations();
		if ($this->dic === null && $all !== []) {
			$this->dic = $all[array_key_last($all)]->getDic();
		}
	}


	public function getDefaultDueDays(): int
	{
		return $this->defaultDueDays;
	}


	public function getDefaultCurrency(): string
	{
		return $this->defaultCurrency;
	}


	/** @throws DomainError kategorie jiné firmy, skupina nebo nevhodný směr */
	public function setDefaultCategories(?FinanceCategory $income, ?FinanceCategory $expense): void
	{
		foreach ([[$income, CategoryDirection::Income], [$expense, CategoryDirection::Expense]] as [$category, $direction]) {
			if ($category === null) {
				continue;
			}
			if ($category->getCompany() !== $this) {
				throw new DomainError('common.tenant_mismatch');
			}
			if ($category->isGroup()) {
				throw new DomainError('finance_category.not_assignable', ['name' => $category->getPath()]);
			}
			if (!$category->getDirection()->allows($direction)) {
				throw new DomainError('finance_category.direction_mismatch', ['name' => $category->getPath()]);
			}
		}
		$this->defaultIncomeCategory = $income;
		$this->defaultExpenseCategory = $expense;
	}


	public function setBankCardAutoMatch(bool $enabled): void
	{
		$this->bankCardAutoMatch = $enabled;
	}


	public function isBankCardAutoMatch(): bool
	{
		return $this->bankCardAutoMatch;
	}


	public function setProformaAutoInvoice(bool $enabled): void
	{
		$this->proformaAutoInvoice = $enabled;
	}


	public function isProformaAutoInvoice(): bool
	{
		return $this->proformaAutoInvoice;
	}


	public function setProformaAutoSendInvoice(bool $enabled): void
	{
		$this->proformaAutoSendInvoice = $enabled;
	}


	public function isProformaAutoSendInvoice(): bool
	{
		return $this->proformaAutoSendInvoice;
	}


	public function getDefaultIncomeCategory(): ?FinanceCategory
	{
		return $this->defaultIncomeCategory;
	}


	public function getDefaultExpenseCategory(): ?FinanceCategory
	{
		return $this->defaultExpenseCategory;
	}


	public function getDefaultNoteBefore(): string
	{
		return $this->defaultNoteBefore;
	}


	public function getDefaultNoteFooter(): string
	{
		return $this->defaultNoteFooter;
	}


	public function getLogo(): ?StoredFile
	{
		return $this->logo;
	}


	public function getLogoSize(): LogoSize
	{
		return $this->logoSize;
	}
}
