<?php

declare(strict_types=1);

namespace App\Model\Recurring;

use App\Model\Account\User;
use App\Model\Company\BankAccount;
use App\Model\Company\Company;
use App\Model\Company\PaymentMethod;
use App\Model\Contact\Contact;
use App\Model\Document\DocumentType;
use App\Model\Document\VatMode;
use App\Model\Finance\FinanceCategory;
use App\Model\NumberSeries\NumberSeries;
use App\Model\Shared\DomainError;
use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Timestamps;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;


/**
 * Šablona pravidelného dokladu: v intervalu vystavuje výzvu k úhradě nebo fakturu
 * s obdobím plnění. Odběratel i ceny se při každém vystavení berou aktuální (kontakt, položky šablony). Plán drží
 * `period_index` (zpracovaná období – vystavená i přeskočená) a odvozený den příštího vystavení `next_issue_on`
 * (NULL = ukončeno), podle kterého plánovač vybírá šablony.
 */
#[ORM\Entity]
#[ORM\Table(name: 'recurring_document')]
#[ORM\Index(columns: ['active', 'next_issue_on'])]
class RecurringDocument implements HasTimestamps
{
	use Timestamps;

	public const int MaxIntervalCount = 60;
	public const int MaxOffsetDays = 365;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: Company::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Company $company;

	#[ORM\Column(type: 'string', length: 255)]
	private string $name;

	#[ORM\ManyToOne(targetEntity: Contact::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
	private Contact $contact;

	#[ORM\Column(type: 'enum', enumType: DocumentType::class, options: ['values' => ['invoice', 'proforma']])]
	private DocumentType $outputType;

	#[ORM\ManyToOne(targetEntity: NumberSeries::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?NumberSeries $numberSeries;

	#[ORM\Column(type: 'string', length: 3, options: ['fixed' => true])]
	private string $currency;

	/** režim DPH vystavovaných dokladů; NULL = podle stavu firmy k DUZP a odběratele */
	#[ORM\Column(type: 'enum', nullable: true, enumType: VatMode::class, options: ['values' => ['none', 'with_vat', 'reverse_charge', 'eu_reverse_charge', 'outside_scope', 'exempt']])]
	private ?VatMode $vatMode = null;

	#[ORM\ManyToOne(targetEntity: BankAccount::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?BankAccount $bankAccount;

	#[ORM\ManyToOne(targetEntity: PaymentMethod::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?PaymentMethod $paymentMethod;

	#[ORM\Column(type: 'smallint', options: ['unsigned' => true])]
	private int $dueDays;

	#[ORM\Column(type: 'text')]
	private string $noteBefore;

	#[ORM\Column(type: 'text')]
	private string $noteFooter;

	#[ORM\ManyToOne(targetEntity: FinanceCategory::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?FinanceCategory $category;

	/** @var list<string> */
	#[ORM\Column(type: 'json')]
	private array $tags;

	#[ORM\Column(type: 'string', length: 10, nullable: true)]
	private ?string $constantSymbol;

	#[ORM\Column(type: 'string', length: 10, nullable: true)]
	private ?string $specificSymbol;

	#[ORM\Column(type: 'enum', enumType: RecurringIntervalUnit::class, options: ['values' => ['month', 'year']])]
	private RecurringIntervalUnit $intervalUnit;

	#[ORM\Column(type: 'smallint', options: ['unsigned' => true])]
	private int $intervalCount;

	#[ORM\Column(type: 'date_immutable')]
	private \DateTimeImmutable $startsOn;

	#[ORM\Column(type: 'date_immutable', nullable: true)]
	private ?\DateTimeImmutable $endsOn;

	#[ORM\Column(type: 'integer', nullable: true, options: ['unsigned' => true])]
	private ?int $maxOccurrences;

	#[ORM\Column(type: 'smallint', options: ['unsigned' => true])]
	private int $issueOffsetDays;

	#[ORM\Column(type: 'boolean')]
	private bool $billInArrears;

	#[ORM\Column(type: 'enum', enumType: RecurringIssueMode::class, options: ['values' => ['draft', 'issue', 'issue_and_send']])]
	private RecurringIssueMode $issueMode;

	/** zpracovaná období (vystavená i přeskočená) – index příštího období */
	#[ORM\Column(type: 'integer', options: ['unsigned' => true, 'default' => 0])]
	private int $periodIndex = 0;

	/** počet vystavených dokladů (limit max_occurrences) */
	#[ORM\Column(type: 'integer', options: ['unsigned' => true, 'default' => 0])]
	private int $occurrences = 0;

	/** den, kdy se má vystavit příští období; NULL = ukončeno */
	#[ORM\Column(type: 'date_immutable', nullable: true)]
	private ?\DateTimeImmutable $nextIssueOn = null;

	#[ORM\Column(type: 'boolean')]
	private bool $active = true;

	#[ORM\Column(type: 'datetime_immutable', nullable: true)]
	private ?\DateTimeImmutable $lastRunAt = null;

	#[ORM\Column(type: 'text', nullable: true)]
	private ?string $lastError = null;

	/**
	 * parametry chyby pro text (např. jméno odběratele)
	 * @var array<string, string|int>|null
	 */
	#[ORM\Column(type: 'json', nullable: true)]
	private ?array $lastErrorParams = null;

	#[ORM\ManyToOne(targetEntity: User::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?User $createdBy;

	/** @var Collection<int, RecurringDocumentItem> */
	#[ORM\OneToMany(targetEntity: RecurringDocumentItem::class, mappedBy: 'recurringDocument', cascade: ['persist', 'remove'], orphanRemoval: true)]
	#[ORM\OrderBy(['position' => 'ASC'])]
	private Collection $items;


	public function __construct(Company $company, ?User $createdBy, RecurringDocumentData $data)
	{
		$this->company = $company;
		$this->createdBy = $createdBy;
		$this->items = new ArrayCollection;
		$this->apply($data, scheduleLocked: false);
	}


	/** Změna šablony platí pro budoucí doklady; začátek a interval nejdou měnit, když už nějaké období proběhlo. */
	public function update(RecurringDocumentData $data): void
	{
		$this->apply($data, scheduleLocked: $this->periodIndex > 0);
	}


	private function apply(RecurringDocumentData $data, bool $scheduleLocked): void
	{
		$name = trim($data->name);
		if ($name === '') {
			throw new DomainError('recurring.name_required');
		}
		if ($data->contact->getAccount()->getId() !== $this->company->getAccountId()) {
			throw new DomainError('common.tenant_mismatch');
		}
		foreach ([$data->numberSeries?->getCompany(), $data->bankAccount?->getCompany(), $data->paymentMethod?->getCompany(), $data->category?->getCompany()] as $company) {
			if ($company !== null && $company->getId() !== $this->company->getId()) {
				throw new DomainError('common.tenant_mismatch');
			}
		}
		if (!in_array($data->outputType, [DocumentType::Invoice, DocumentType::Proforma], true)) {
			throw new DomainError('recurring.output_type_invalid');
		}
		if ($data->numberSeries !== null && $data->numberSeries->getDocumentType() !== $data->outputType) {
			throw new DomainError('invoice.series_type_mismatch');
		}
		if ($data->items === []) {
			throw new DomainError('invoice.issue.no_items');
		}
		if ($data->intervalCount < 1 || $data->intervalCount > self::MaxIntervalCount) {
			throw new DomainError('recurring.interval_invalid');
		}
		if ($data->issueOffsetDays < 0 || $data->issueOffsetDays > self::MaxOffsetDays) {
			throw new DomainError('recurring.offset_invalid');
		}
		if ($data->endsOn !== null && $data->endsOn < $data->startsOn) {
			throw new DomainError('recurring.ends_before_start');
		}
		if ($data->maxOccurrences !== null && $data->maxOccurrences < 1) {
			throw new DomainError('recurring.max_occurrences_invalid');
		}
		$unknown = PeriodPlaceholders::unknown(implode("\n", [$data->noteBefore, $data->noteFooter, ...array_map(static fn($i) => $i->name, $data->items)]));
		if ($unknown !== []) {
			throw new DomainError('recurring.unknown_placeholder', ['placeholder' => '{' . $unknown[0] . '}']);
		}
		if ($scheduleLocked && ($data->startsOn != $this->startsOn || $data->intervalUnit !== $this->intervalUnit || $data->intervalCount !== $this->intervalCount)) {
			throw new DomainError('recurring.schedule_locked');
		}

		$this->name = mb_substr($name, 0, 255);
		$this->contact = $data->contact;
		$this->outputType = $data->outputType;
		$this->numberSeries = $data->numberSeries;
		$this->currency = $data->currency;
		$this->bankAccount = $data->bankAccount;
		$this->paymentMethod = $data->paymentMethod;
		$this->dueDays = max(0, $data->dueDays);
		$this->noteBefore = $data->noteBefore;
		$this->noteFooter = $data->noteFooter;
		$this->category = $data->category;
		$this->tags = array_values(array_unique(array_filter(array_map('trim', $data->tags))));
		$this->constantSymbol = $data->constantSymbol === '' ? null : $data->constantSymbol;
		$this->specificSymbol = $data->specificSymbol === '' ? null : $data->specificSymbol;
		$this->intervalUnit = $data->intervalUnit;
		$this->intervalCount = $data->intervalCount;
		$this->startsOn = $data->startsOn;
		$this->endsOn = $data->endsOn;
		$this->maxOccurrences = $data->maxOccurrences;
		$this->issueOffsetDays = $data->issueOffsetDays;
		$this->billInArrears = $data->billInArrears;
		$this->issueMode = $data->issueMode;
		$this->vatMode = $data->vatMode;
		$this->items->clear();
		foreach ($data->items as $position => $item) {
			$this->items->add(new RecurringDocumentItem($this, $position + 1, $item));
		}
		$this->refreshNextIssue();
	}


	public function schedule(): RecurringSchedule
	{
		return new RecurringSchedule($this->startsOn, $this->intervalUnit, $this->intervalCount, $this->issueOffsetDays, $this->billInArrears);
	}


	/**
	 * příští nezpracované období [od, do], null = šablona je ukončená (konec, počet)
	 * @return array{\DateTimeImmutable, \DateTimeImmutable}|null
	 */
	public function nextPeriod(): ?array
	{
		if ($this->maxOccurrences !== null && $this->occurrences >= $this->maxOccurrences) {
			return null;
		}
		$period = $this->schedule()->period($this->periodIndex);
		if ($this->endsOn !== null && $period[0] > $this->endsOn) {
			return null;
		}
		return $period;
	}


	public function isFinished(): bool
	{
		return $this->nextPeriod() === null;
	}


	/** vystavený doklad za příští období: posun plánu */
	public function markIssued(\DateTimeImmutable $now): void
	{
		$this->assertNotFinished();
		$this->periodIndex++;
		$this->occurrences++;
		$this->lastRunAt = $now;
		$this->lastError = null;
		$this->lastErrorParams = null;
		$this->refreshNextIssue();
	}


	/** přeskočení příštího období bez dokladu */
	public function skip(): void
	{
		$this->assertNotFinished();
		$this->periodIndex++;
		$this->refreshNextIssue();
	}


	/**
	 * chyba při vystavení (kód chyby a parametry textu): šablona se neposune, plánovač to zkusí další den
	 * @param array<string, string|int> $params
	 */
	public function fail(string $error, array $params, \DateTimeImmutable $now): void
	{
		$this->lastRunAt = $now;
		$this->lastError = mb_substr($error, 0, 2000);
		$this->lastErrorParams = $params === [] ? null : $params;
	}


	public function pause(): void
	{
		$this->active = false;
	}


	public function resume(): void
	{
		$this->active = true;
		$this->lastError = null;
		$this->lastErrorParams = null;
	}


	private function assertNotFinished(): void
	{
		if ($this->isFinished()) {
			throw new DomainError('recurring.finished');
		}
	}


	private function refreshNextIssue(): void
	{
		$this->nextIssueOn = $this->isFinished() ? null : $this->schedule()->issueOn($this->periodIndex);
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


	public function getContact(): Contact
	{
		return $this->contact;
	}


	public function getOutputType(): DocumentType
	{
		return $this->outputType;
	}


	public function getNumberSeries(): ?NumberSeries
	{
		return $this->numberSeries;
	}


	public function getVatMode(): ?VatMode
	{
		return $this->vatMode;
	}


	public function getCurrency(): string
	{
		return $this->currency;
	}


	public function getBankAccount(): ?BankAccount
	{
		return $this->bankAccount;
	}


	public function getPaymentMethod(): ?PaymentMethod
	{
		return $this->paymentMethod;
	}


	public function getDueDays(): int
	{
		return $this->dueDays;
	}


	public function getNoteBefore(): string
	{
		return $this->noteBefore;
	}


	public function getNoteFooter(): string
	{
		return $this->noteFooter;
	}


	public function getCategory(): ?FinanceCategory
	{
		return $this->category;
	}


	/** @return list<string> */
	public function getTags(): array
	{
		return $this->tags;
	}


	public function getConstantSymbol(): ?string
	{
		return $this->constantSymbol;
	}


	public function getSpecificSymbol(): ?string
	{
		return $this->specificSymbol;
	}


	public function getIntervalUnit(): RecurringIntervalUnit
	{
		return $this->intervalUnit;
	}


	public function getIntervalCount(): int
	{
		return $this->intervalCount;
	}


	public function getStartsOn(): \DateTimeImmutable
	{
		return $this->startsOn;
	}


	public function getEndsOn(): ?\DateTimeImmutable
	{
		return $this->endsOn;
	}


	public function getMaxOccurrences(): ?int
	{
		return $this->maxOccurrences;
	}


	public function getIssueOffsetDays(): int
	{
		return $this->issueOffsetDays;
	}


	public function isBillInArrears(): bool
	{
		return $this->billInArrears;
	}


	public function getIssueMode(): RecurringIssueMode
	{
		return $this->issueMode;
	}


	public function getPeriodIndex(): int
	{
		return $this->periodIndex;
	}


	public function getOccurrences(): int
	{
		return $this->occurrences;
	}


	public function getNextIssueOn(): ?\DateTimeImmutable
	{
		return $this->nextIssueOn;
	}


	public function isActive(): bool
	{
		return $this->active;
	}


	public function getLastRunAt(): ?\DateTimeImmutable
	{
		return $this->lastRunAt;
	}


	public function getLastError(): ?string
	{
		return $this->lastError;
	}


	/** @return array<string, string|int> */
	public function getLastErrorParams(): array
	{
		return $this->lastErrorParams ?? [];
	}


	/** @return list<RecurringDocumentItem> */
	public function getItems(): array
	{
		return array_values($this->items->toArray());
	}
}
