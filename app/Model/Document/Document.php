<?php

declare(strict_types=1);

namespace App\Model\Document;

use App\Model\Account\User;
use App\Model\Company\BankAccount;
use App\Model\Company\Company;
use App\Model\Company\LogoSize;
use App\Model\Company\PaymentMethod;
use App\Model\Company\VatStatus;
use App\Model\Contact\Contact;
use App\Model\DocumentImport\DocumentImport;
use App\Model\File\StoredFile;
use App\Model\Finance\CategoryDirection;
use App\Model\Finance\FinanceCategory;
use App\Model\NumberSeries\DocumentNumber;
use App\Model\NumberSeries\NumberFormat;
use App\Model\NumberSeries\NumberSeries;
use App\Model\Recurring\RecurringDocument;
use App\Model\Payment\BankTransaction;
use App\Model\Payment\Payment;
use App\Model\Shared\BankSnapshot;
use App\Model\Shared\DomainError;
use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Money;
use App\Model\Shared\PartySnapshot;
use App\Model\Shared\Rounding;
use App\Model\Shared\Timestamps;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money as BrickMoney;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;


/**
 * Doklad s úplným snapshotem obou stran a uloženými součty.
 *
 * Stavy: draft → issued → cancelled; stav úhrady je odvozený z plateb. Vystavený doklad jde upravovat, dokud
 * není zamčený (locked_at) – zamyká ho odeslání e-mailem, ruční označení „odesláno“ nebo import; číslo, řada
 * a VS se po vystavení nemění nikdy. Zamčený nebo stornovaný doklad: jen platby, interní poznámka, štítky,
 * storno a odemknutí. Mutace obsahu hlídá assertEditable(), druhou pojistkou je
 * Infrastructure\Doctrine\DocumentImmutabilityListener a třetí trigger na document_item.
 */
#[ORM\Entity]
#[ORM\Table(name: 'document')]
#[ORM\UniqueConstraint(columns: ['company_id', 'number'])]
#[ORM\Index(columns: ['company_id', 'status', 'issue_date'])]
#[ORM\Index(columns: ['company_id', 'variable_symbol'])]
#[ORM\Index(columns: ['company_id', 'payment_status'])]
#[ORM\Index(columns: ['company_id', 'sent_at'])]
#[ORM\Index(columns: ['company_id', 'direction', 'status', 'issue_date'])]
#[ORM\UniqueConstraint(name: 'uniq_document_recurring_period', columns: ['recurring_document_id', 'period_from'])]
class Document implements HasTimestamps
{
	use Timestamps;

	/** sloupce, které se smí změnit i na zamčeném nebo stornovaném dokladu (DocumentImmutabilityListener) */
	public const array MutableAfterLock = [
		'paidAmount', 'paidAmount.amount', 'paidAmount.currency', 'paymentStatus', 'internalNote', 'tags', 'category',
		'status', 'cancelledAt', 'cancelledReason', 'sentAt', 'lockedAt', 'updatedAt',
		// výzva k úhradě: vyřízení fakturou a znovuotevření po stornu faktury (obsah výzvy se nemění)
		'relatedDocument', 'settledAt', 'settledAmount',
	];

	/** sloupce, které se po vystavení nemění nikdy (ani na nezamčeném dokladu) */
	public const array ImmutableAfterIssue = [
		'company', 'type', 'direction', 'number', 'variableSymbol', 'numberSeries', 'issuedAt', 'issuedBy', 'createdAt', 'createdBy', 'import', 'sourceFile',
	];

	/** přijatý doklad: po zaevidování se nemění jen interní číslo a identita (VS je dodavatele, jde opravit) */
	public const array ImmutableAfterRecord = [
		'company', 'type', 'direction', 'number', 'numberSeries', 'issuedAt', 'issuedBy', 'createdAt', 'createdBy',
	];

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: Company::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Company $company;

	#[ORM\Column(type: 'enum', enumType: DocumentType::class, options: ['values' => ['invoice', 'proforma', 'tax_document', 'correction', 'quote', 'order', 'receipt']])]
	private DocumentType $type;

	/** vydaný, nebo přijatý doklad (u přijatého je supplier_* dodavatel a customer_* naše firma) */
	#[ORM\Column(type: 'enum', enumType: DocumentDirection::class, options: ['values' => ['issued', 'received'], 'default' => 'issued'])]
	private DocumentDirection $direction = DocumentDirection::Issued;

	/** přijatý doklad: číslo dokladu dodavatele (evidenční číslo pro kontrolní hlášení) */
	#[ORM\Column(type: 'string', length: 50, nullable: true)]
	private ?string $supplierNumber = null;

	/** přijatý doklad: datum přijetí (doručení) – nárok na odpočet nejdřív za období, kdy doklad máme */
	#[ORM\Column(type: 'date_immutable', nullable: true)]
	private ?\DateTimeImmutable $receivedAt = null;

	/** přijatý doklad: nárok na odpočet DPH (plátce; zatím jen uloženo) */
	#[ORM\Column(type: 'boolean', options: ['default' => true])]
	private bool $vatDeductible = true;

	/** poměrný odpočet v % */
	#[ORM\Column(type: 'smallint', options: ['default' => 100, 'unsigned' => true])]
	private int $vatDeductionRatio = 100;

	/** období uplatnění odpočtu YYYY-MM = pozdější z měsíce DUZP a měsíce přijetí (§ 73 ZDPH) */
	#[ORM\Column(type: 'string', length: 7, nullable: true)]
	private ?string $vatDeductionPeriod = null;

	/** přepis daňové uznatelnosti kategorie (null = podle kategorie) */
	#[ORM\Column(type: 'boolean', nullable: true)]
	private ?bool $taxDeductible = null;

	/** ceny položek zadané včetně DPH (přijatý doklad) */
	#[ORM\Column(type: 'boolean', options: ['default' => false])]
	private bool $pricesIncludeVat = false;

	/** celkem podle dokladu dodavatele (kontrola výpočtu; v měně dokladu) */
	#[ORM\Column(type: 'decimal', precision: 15, scale: 2, nullable: true)]
	private ?string $declaredTotal = null;

	#[ORM\Column(type: 'enum', enumType: DocumentStatus::class, options: ['values' => ['draft', 'issued', 'cancelled']])]
	private DocumentStatus $status = DocumentStatus::Draft;

	#[ORM\Column(type: 'enum', enumType: PaymentStatus::class, options: ['values' => ['unpaid', 'partially_paid', 'paid', 'overpaid']])]
	private PaymentStatus $paymentStatus = PaymentStatus::Unpaid;

	#[ORM\ManyToOne(targetEntity: NumberSeries::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
	private ?NumberSeries $numberSeries = null;

	#[ORM\Column(type: 'string', length: 20, nullable: true)]
	private ?string $number = null;

	#[ORM\Column(type: 'string', length: 10, nullable: true)]
	private ?string $variableSymbol = null;

	#[ORM\Column(type: 'string', length: 10, nullable: true)]
	private ?string $constantSymbol = null;

	#[ORM\Column(type: 'string', length: 10, nullable: true)]
	private ?string $specificSymbol = null;

	#[ORM\ManyToOne(targetEntity: Contact::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?Contact $contact = null;

	#[ORM\Column(type: 'date_immutable')]
	private \DateTimeImmutable $issueDate;

	/** DUZP – u neplátce = datum vystavení */
	#[ORM\Column(type: 'date_immutable', nullable: true)]
	private ?\DateTimeImmutable $taxableSupplyDate = null;

	#[ORM\Column(type: 'date_immutable')]
	private \DateTimeImmutable $dueDate;

	/** období plnění / předplatného od–do (PDF, e-mail; faktura z výzvy ho přebírá) */
	#[ORM\Column(type: 'date_immutable', nullable: true)]
	private ?\DateTimeImmutable $periodFrom = null;

	#[ORM\Column(type: 'date_immutable', nullable: true)]
	private ?\DateTimeImmutable $periodTo = null;

	#[ORM\Column(type: 'string', length: 3, options: ['fixed' => true])]
	private string $currency;

	/** kurz k CZK */
	#[ORM\Column(type: 'decimal', precision: 12, scale: 6, options: ['default' => '1.000000'])]
	private string $exchangeRate = '1.000000';

	#[ORM\Column(type: 'string', length: 2, options: ['fixed' => true, 'default' => 'cs'])]
	private string $language = 'cs';

	#[ORM\ManyToOne(targetEntity: PaymentMethod::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
	private ?PaymentMethod $paymentMethod = null;

	#[ORM\ManyToOne(targetEntity: BankAccount::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
	private ?BankAccount $bankAccount = null;

	#[ORM\Column(type: 'enum', enumType: Rounding::class, options: ['values' => ['none', 'whole_currency'], 'default' => 'none'])]
	private Rounding $rounding = Rounding::None;

	#[ORM\Column(type: 'enum', enumType: VatMode::class, options: ['values' => ['none', 'with_vat', 'reverse_charge', 'eu_reverse_charge', 'outside_scope', 'exempt'], 'default' => 'none'])]
	private VatMode $vatMode = VatMode::None;

	/** důvod opravy u opravného daňového dokladu (§ 45 odst. 1 písm. b)) */
	#[ORM\Column(type: 'string', length: 255, nullable: true)]
	private ?string $correctionReason = null;

	/** nepersistováno: režim na vstupu nezadaný – vybere se výchozí podle stavu k DUZP a odběratele */
	private bool $vatModeAuto = false;

	/** daň v Kč u vydaného dokladu v cizí měně (kurz dokladu, souhrn po sazbách), jinak null */
	#[ORM\Column(type: 'decimal', precision: 15, scale: 2, nullable: true)]
	private ?string $vatTotalNative = null;

	#[ORM\Column(type: 'boolean', options: ['default' => false])]
	private bool $reverseCharge = false;

	#[ORM\Column(type: 'string', length: 255, nullable: true)]
	private ?string $exemptionReason = null;

	#[ORM\Embedded(class: Money::class, columnPrefix: 'subtotal_')]
	private Money $subtotal;

	#[ORM\Embedded(class: Money::class, columnPrefix: 'vat_total_')]
	private Money $vatTotal;

	#[ORM\Embedded(class: Money::class, columnPrefix: 'rounding_adjustment_')]
	private Money $roundingAdjustment;

	#[ORM\Embedded(class: Money::class, columnPrefix: 'total_')]
	private Money $total;

	/** v CZK */
	#[ORM\Embedded(class: Money::class, columnPrefix: 'native_total_')]
	private Money $nativeTotal;

	/** součet plateb v měně dokladu */
	#[ORM\Embedded(class: Money::class, columnPrefix: 'paid_amount_')]
	private Money $paidAmount;

	#[ORM\Embedded(class: PartySnapshot::class, columnPrefix: 'supplier_')]
	private PartySnapshot $supplier;

	#[ORM\Column(type: 'text')]
	private string $supplierRegistryText = '';

	#[ORM\Column(type: 'boolean', options: ['default' => false])]
	private bool $supplierVatPayer = false;

	/** stav dodavatele vůči DPH k DUZP (snapshot při vystavení) */
	#[ORM\Column(type: 'enum', enumType: VatStatus::class, options: ['values' => ['none', 'identified', 'payer'], 'default' => 'none'])]
	private VatStatus $supplierVatStatus = VatStatus::None;

	#[ORM\Column(type: 'string', length: 50, nullable: true)]
	private ?string $supplierPhone = null;

	#[ORM\Embedded(class: BankSnapshot::class, columnPrefix: 'supplier_')]
	private BankSnapshot $supplierBank;

	#[ORM\Embedded(class: PartySnapshot::class, columnPrefix: 'customer_')]
	private PartySnapshot $customer;

	#[ORM\Column(type: 'text')]
	private string $noteBefore = '';

	#[ORM\Column(type: 'text')]
	private string $noteFooter = '';

	#[ORM\Column(type: 'text')]
	private string $internalNote = '';

	/** @var list<string> */
	#[ORM\Column(type: 'json')]
	private array $tags = [];

	/** kategorie příjmu / výdaje – výchozí pro položky bez vlastní kategorie; interní údaj, jde měnit i po zamčení */
	#[ORM\ManyToOne(targetEntity: FinanceCategory::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?FinanceCategory $category = null;

	/** výzva → aktuální (nestornovaná) faktura, faktura → výzva, ze které vznikla */
	#[ORM\ManyToOne(targetEntity: self::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?Document $relatedDocument = null;

	/** doklad vystavený z šablony pravidelného dokladu (jedno období šablony = nejvýš jeden doklad) */
	#[ORM\ManyToOne(targetEntity: RecurringDocument::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?RecurringDocument $recurringDocument = null;

	/** výzva: kdy byla vyřízena fakturou (platby převedeny na fakturu); stav úhrady výzvy se tím zmrazí */
	#[ORM\Column(type: 'datetime_immutable', nullable: true)]
	private ?\DateTimeImmutable $settledAt = null;

	/** výzva: uhrazená částka v okamžiku vyřízení (platby jsou pak u faktury) */
	#[ORM\Column(type: 'decimal', precision: 15, scale: 2, nullable: true)]
	private ?string $settledAmount = null;

	#[ORM\Column(type: 'string', length: 64, nullable: true, options: ['fixed' => true])]
	private ?string $contentHash = null;

	#[ORM\ManyToOne(targetEntity: StoredFile::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?StoredFile $pdfFile = null;

	#[ORM\Column(type: 'string', length: 10, nullable: true)]
	private ?string $pdfTemplateVersion = null;

	/** snapshot loga dodavatele do hlavičky PDF (spolu se snapshotem dodavatele; soubor loga se nemaže) */
	#[ORM\ManyToOne(targetEntity: StoredFile::class)]
	#[ORM\JoinColumn(name: 'supplier_logo_file_id', nullable: true, onDelete: 'SET NULL')]
	private ?StoredFile $supplierLogo = null;

	/** velikost loga v PDF v okamžiku vystavení */
	#[ORM\Column(type: 'enum', enumType: LogoSize::class, options: ['values' => ['small', 'medium', 'large'], 'default' => 'large'])]
	private LogoSize $supplierLogoSize = LogoSize::Large;

	#[ORM\Column(type: 'datetime_immutable', nullable: true)]
	private ?\DateTimeImmutable $issuedAt = null;

	#[ORM\ManyToOne(targetEntity: User::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?User $issuedBy = null;

	#[ORM\Column(type: 'datetime_immutable', nullable: true)]
	private ?\DateTimeImmutable $cancelledAt = null;

	#[ORM\Column(type: 'string', length: 255, nullable: true)]
	private ?string $cancelledReason = null;

	/** první odeslání odběrateli (e-mail, ruční označení, import) */
	#[ORM\Column(type: 'datetime_immutable', nullable: true)]
	private ?\DateTimeImmutable $sentAt = null;

	/** zámek obsahu: nastaví odeslání, zruší výslovné odemknutí */
	#[ORM\Column(type: 'datetime_immutable', nullable: true)]
	private ?\DateTimeImmutable $lockedAt = null;

	/** smazání vystaveného dokladu (soft delete): řádek i PDF zůstávají pro audit, v seznamech a součtech není */
	#[ORM\Column(type: 'datetime_immutable', nullable: true)]
	private ?\DateTimeImmutable $deletedAt = null;

	/** původní číslo smazaného dokladu (number se uvolní pro další doklad – unikátní index) */
	#[ORM\Column(type: 'string', length: 20, nullable: true)]
	private ?string $deletedNumber = null;

	#[ORM\ManyToOne(targetEntity: User::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?User $createdBy;

	/** dávka migrace, ze které doklad pochází (null = vystavený v aplikaci) */
	#[ORM\ManyToOne(targetEntity: DocumentImport::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?DocumentImport $import = null;

	/** původní soubor importovaného dokladu (ISDOC …) */
	#[ORM\ManyToOne(targetEntity: StoredFile::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?StoredFile $sourceFile = null;

	/** @var Collection<int, DocumentItem> */
	#[ORM\OneToMany(targetEntity: DocumentItem::class, mappedBy: 'document', cascade: ['persist', 'remove'], orphanRemoval: true)]
	#[ORM\OrderBy(['position' => 'ASC'])]
	private Collection $items;

	/** @var Collection<int, DocumentVatSummary> */
	#[ORM\OneToMany(targetEntity: DocumentVatSummary::class, mappedBy: 'document', cascade: ['persist', 'remove'], orphanRemoval: true)]
	private Collection $vatSummaries;

	/** @var Collection<int, Payment> */
	#[ORM\OneToMany(targetEntity: Payment::class, mappedBy: 'document', cascade: ['persist'])]
	#[ORM\OrderBy(['paidOn' => 'ASC', 'id' => 'ASC'])]
	private Collection $payments;

	/** @var Collection<int, DocumentAttachment> */
	#[ORM\OneToMany(targetEntity: DocumentAttachment::class, mappedBy: 'document', cascade: ['persist'], orphanRemoval: true)]
	#[ORM\OrderBy(['sortOrder' => 'ASC', 'id' => 'ASC'])]
	private Collection $attachments;


	public function __construct(Company $company, DocumentType $type, ?User $createdBy, DraftData|ReceivedData $data, DocumentCalculator $calculator)
	{
		$this->direction = $data instanceof ReceivedData ? DocumentDirection::Received : DocumentDirection::Issued;
		$this->company = $company;
		$this->type = $type;
		$this->createdBy = $createdBy;
		$this->currency = $company->getDefaultCurrency();
		$this->items = new ArrayCollection;
		$this->vatSummaries = new ArrayCollection;
		$this->payments = new ArrayCollection;
		$this->attachments = new ArrayCollection;
		// každé embeddable pole vlastní instance (Doctrine je sleduje odděleně)
		$this->subtotal = Money::zero($this->currency);
		$this->vatTotal = Money::zero($this->currency);
		$this->roundingAdjustment = Money::zero($this->currency);
		$this->total = Money::zero($this->currency);
		$this->paidAmount = Money::zero($this->currency);
		$this->nativeTotal = Money::zero('CZK');
		$this->supplier = new PartySnapshot;
		$this->customer = new PartySnapshot;
		$this->supplierBank = new BankSnapshot;
		$this->noteBefore = $company->getDefaultNoteBefore();
		$this->noteFooter = $company->getDefaultNoteFooter();
		if ($data instanceof ReceivedData) {
			if (!in_array($type, [DocumentType::Invoice, DocumentType::Receipt], true)) {
				throw new \LogicException('Přijatý doklad je faktura nebo účtenka.');
			}
			$this->noteBefore = '';
			$this->noteFooter = '';
			$this->vatMode = VatMode::WithVat;
			$this->updateReceived($data, $calculator);
		} else {
			$this->updateDraft($data, $calculator);
		}
	}


	// ---------------------------------------------------------------- přijatý doklad

	/**
	 * Obsah přijatého dokladu – koncept i zaevidovaný (zůstává editovatelný); stornovaný ne.
	 * Dodavatel z kontaktu (snapshot) nebo inline, odběratel = naše firma. U zaevidovaného se znovu ověří náležitosti.
	 */
	public function updateReceived(ReceivedData $data, DocumentCalculator $calculator): void
	{
		$this->assertReceived();
		if ($this->status === DocumentStatus::Cancelled) {
			throw DocumentNotEditable::locked($this->status);
		}
		foreach ([$data->contact?->getAccount(), $data->paymentMethod?->getCompany()->getAccount()] as $account) {
			if ($account !== null && $account->getId() !== $this->company->getAccountId()) {
				throw new DomainError('common.tenant_mismatch');
			}
		}
		if ($data->numberSeries !== null && ($data->numberSeries->getCompany()->getId() !== $this->company->getId() || $data->numberSeries->getDirection() !== DocumentDirection::Received)) {
			throw new DomainError('received.series_mismatch');
		}
		if ($this->status === DocumentStatus::Draft) {
			$this->numberSeries = $data->numberSeries;
		}
		$this->contact = $data->contact;
		$this->supplier = $data->contact?->toSnapshot() ?? $data->supplier;
		$this->supplierBank = $data->supplierBank;
		$this->refreshCompanyAsCustomer();
		$this->supplierNumber = self::emptyToNull($data->supplierNumber);
		$this->issueDate = $data->issueDate;
		$this->taxableSupplyDate = $data->taxableSupplyDate;
		$this->receivedAt = $data->receivedAt;
		$this->dueDate = $data->dueDate;
		$this->paymentMethod = $data->paymentMethod;
		$this->bankAccount = null;
		$this->variableSymbol = self::emptyToNull($data->variableSymbol);
		$this->constantSymbol = self::emptyToNull($data->constantSymbol);
		$this->specificSymbol = self::emptyToNull($data->specificSymbol);
		$this->rounding = $data->paymentMethod?->getRounding() ?? Rounding::None;
		$this->pricesIncludeVat = $data->pricesIncludeVat;
		$this->taxDeductible = $data->taxDeductible;
		$this->vatDeductible = $data->vatDeductible;
		if ($data->vatDeductionRatio < 0 || $data->vatDeductionRatio > 100) {
			throw new DomainError('received.vat_ratio_range');
		}
		$this->vatDeductionRatio = $data->vatDeductionRatio;
		$this->reverseCharge = $data->reverseCharge;
		// odpočet jen plátce k DUZP přijatého plnění; identifikovaná osoba ani neplátce nárok nemají
		if ($this->company->vatStatusAt($data->taxableSupplyDate) !== VatStatus::Payer) {
			$this->vatDeductible = false;
		}
		$this->internalNote = $data->note;
		$this->applyCurrency($data->currency ?? $this->currency, $data->exchangeRate);
		$this->declaredTotal = $data->declaredTotal === null ? null : (string) $data->declaredTotal->getAmount();
		$current = $this->usedCategories();
		$this->category = $this->checkCategory($data->category, $current);
		foreach ($data->items as $item) {
			$this->checkCategory($item->category, $current);
		}
		$this->items->clear();
		foreach ($data->items as $position => $item) {
			$this->items->add(new DocumentItem($this, $position + 1, $item));
		}
		$this->recalculate($calculator);
		$this->vatDeductionPeriod = $this->computeVatDeductionPeriod();
		if ($this->status === DocumentStatus::Issued) {
			$this->assertReceivedValid();
			$this->contentHash = ContentHash::of($this->canonicalData());
		}
	}


	/**
	 * draft → zaevidovaný (status issued): interní číslo z řady přijatých dokladů, kontroly náležitostí, hash.
	 * Bez PDF a bez zámku – doklad zůstává editovatelný.
	 */
	public function record(DocumentNumber $number, ?User $recordedBy, \DateTimeImmutable $now): void
	{
		$this->assertReceived();
		$this->assertDraft();
		if ($this->numberSeries === null) {
			throw new DomainError('invoice.issue.no_series');
		}
		if ($number->seriesId !== $this->numberSeries->getId()) {
			throw new \LogicException('Číslo nepatří řadě dokladu.');
		}
		$this->assertReceivedValid();
		if ($this->contact !== null) {
			$this->supplier = $this->contact->toSnapshot();
		}
		$this->refreshCompanyAsCustomer();
		$this->number = $number->number;
		$this->status = DocumentStatus::Issued;
		$this->issuedAt = $now;
		$this->issuedBy = $recordedBy;
		$this->contentHash = ContentHash::of($this->canonicalData());
	}


	/** náležitosti přijatého dokladu (zaevidování a úprava zaevidovaného) */
	private function assertReceivedValid(): void
	{
		if ($this->items->isEmpty()) {
			throw new DomainError('invoice.issue.no_items');
		}
		if ($this->supplier->isEmpty()) {
			throw new DomainError('received.no_supplier');
		}
		if ($this->type === DocumentType::Invoice && $this->supplierNumber === null) {
			throw new DomainError('received.no_supplier_number');
		}
		if ($this->taxableSupplyDate !== null && $this->receivedAt !== null && $this->taxableSupplyDate > $this->receivedAt) {
			throw new DomainError('received.supply_after_received');
		}
		if ($this->dueDate < $this->issueDate) {
			throw new DomainError('invoice.issue.due_before_issue');
		}
		if (!$this->total->toMoney()->isPositive()) {
			throw new DomainError('invoice.issue.total_not_positive');
		}
	}


	/** opravný daňový doklad: jen snížení – záporný součet nejvýš do výše původní faktury, důvod povinný */
	private function assertCorrectionValid(): void
	{
		$original = $this->relatedDocument ?? throw new DomainError('correction.original_missing');
		if (!$this->total->toMoney()->isNegative()) {
			throw new DomainError('correction.total_not_negative');
		}
		if ($this->total->toMoney()->abs()->isGreaterThan($original->getTotal())) {
			throw new DomainError('correction.exceeds_original', ['total' => (string) $original->getTotal()->getAmount()]);
		}
		if ($this->correctionReason === null) {
			throw new DomainError('correction.reason_required');
		}
	}


	/** náležitosti daňového dokladu podle režimu (§ 29); výzva k úhradě není daňový doklad */
	private function assertVatContentValid(): void
	{
		if ($this->isProforma()) {
			return;
		}
		if ($this->taxableSupplyDate !== null && $this->taxableSupplyDate > $this->issueDate) {
			throw new DomainError('invoice.issue.supply_after_issue');
		}
		$mode = $this->vatMode;
		if ($mode->requiresSupplierDic() && ($this->company->vatRegistrationAt($this->vatDecisiveDate())?->getDic() ?? $this->supplier->dic) === null) {
			throw new DomainError('invoice.issue.vat_supplier_dic');
		}
		$customer = $this->contact?->toSnapshot() ?? $this->customer;
		$customerDic = strtoupper(str_replace(' ', '', (string) $customer->dic));
		if ($mode->isReverseCharge() && $customerDic === '') {
			throw new DomainError('invoice.issue.vat_customer_dic');
		}
		if ($mode === VatMode::EuReverseCharge && (!preg_match('~^[A-Z]{2}[0-9A-Z]{2,12}$~D', $customerDic) || str_starts_with($customerDic, 'CZ'))) {
			throw new DomainError('invoice.issue.vat_customer_eu_dic');
		}
		if ($mode === VatMode::ReverseCharge && !str_starts_with($customerDic, 'CZ')) {
			throw new DomainError('invoice.issue.vat_customer_dic');
		}
		if ($mode === VatMode::Exempt && $this->exemptionReason === null) {
			throw new DomainError('invoice.issue.vat_exemption_reason');
		}
	}


	/** pozdější z měsíce DUZP a měsíce přijetí dokladu */
	private function computeVatDeductionPeriod(): ?string
	{
		$dates = array_filter([$this->taxableSupplyDate, $this->receivedAt]);
		return $dates === [] ? null : max($dates)->format('Y-m');
	}


	/** u přijatého dokladu je odběratel naše firma */
	private function refreshCompanyAsCustomer(): void
	{
		$address = $this->company->getAddress();
		$this->customer = new PartySnapshot(
			$this->company->getName(), $this->company->getIco(), $this->company->getDic(),
			$address->street, $address->city, $address->zip, $address->country, $this->company->getEmail(),
		);
	}


	/**
	 * Odchylka spočtené celkové částky od částky podle dokladu dodavatele nad 1 Kč (v měně dokladu) – varování,
	 * ne chyba (dodavatelé zaokrouhlují různě). null = bez odchylky nebo bez zadané částky.
	 */
	public function declaredTotalDifference(): ?BrickMoney
	{
		if ($this->declaredTotal === null) {
			return null;
		}
		$diff = $this->total->toMoney()->minus(BrickMoney::of($this->declaredTotal, $this->currency));
		return $diff->abs()->isGreaterThan(BrickMoney::of(1, $this->currency)) ? $diff : null;
	}


	public const int MaxAttachments = 10;


	/**
	 * Příloha (scan / originál); první je hlavní (náhled). Jde i na zaevidovaném a stornovaném dokladu.
	 * @throws DomainError limit počtu příloh, soubor jiné firmy
	 */
	public function addAttachment(StoredFile $file, ?User $createdBy): DocumentAttachment
	{
		if ($this->attachments->count() >= self::MaxAttachments) {
			throw new DomainError('attachment.too_many', ['max' => self::MaxAttachments]);
		}
		if ($file->getCompanyId() !== $this->company->getId()) {
			throw new DomainError('common.tenant_mismatch');
		}
		$order = 0;
		foreach ($this->attachments as $existing) {
			$order = max($order, $existing->getSortOrder() + 1);
		}
		$attachment = new DocumentAttachment($this, $file, $this->attachments->isEmpty(), $order, $createdBy);
		$this->attachments->add($attachment);
		return $attachment;
	}


	/** odebere přílohu; byla-li hlavní, hlavní se stane další v pořadí */
	public function removeAttachment(DocumentAttachment $attachment): void
	{
		$this->attachments->removeElement($attachment);
		if ($attachment->isPrimary()) {
			($this->attachments->first() ?: null)?->setPrimary(true);
		}
	}


	public function setPrimaryAttachment(DocumentAttachment $primary): void
	{
		foreach ($this->attachments as $attachment) {
			$attachment->setPrimary($attachment === $primary);
		}
	}


	public function findAttachment(int $id): ?DocumentAttachment
	{
		foreach ($this->attachments as $attachment) {
			if ($attachment->getId() === $id) {
				return $attachment;
			}
		}
		return null;
	}


	/** @return list<DocumentAttachment> hlavní první */
	public function getAttachments(): array
	{
		$list = $this->attachments->getValues();
		usort($list, static fn(DocumentAttachment $a, DocumentAttachment $b): int => [$b->isPrimary(), $a->getSortOrder()] <=> [$a->isPrimary(), $b->getSortOrder()]);
		return $list;
	}


	public function isReceived(): bool
	{
		return $this->direction === DocumentDirection::Received;
	}


	private function assertReceived(): void
	{
		if ($this->direction !== DocumentDirection::Received) {
			throw new \LogicException('Operace jen pro přijatý doklad.');
		}
	}


	public function getDirection(): DocumentDirection
	{
		return $this->direction;
	}


	public function getSupplierNumber(): ?string
	{
		return $this->supplierNumber;
	}


	public function getReceivedAt(): ?\DateTimeImmutable
	{
		return $this->receivedAt;
	}


	public function isVatDeductible(): bool
	{
		return $this->vatDeductible;
	}


	public function getVatDeductionRatio(): int
	{
		return $this->vatDeductionRatio;
	}


	public function getVatDeductionPeriod(): ?string
	{
		return $this->vatDeductionPeriod;
	}


	public function getTaxDeductible(): ?bool
	{
		return $this->taxDeductible;
	}


	public function pricesIncludeVat(): bool
	{
		return $this->pricesIncludeVat;
	}


	public function getDeclaredTotal(): ?BrickMoney
	{
		return $this->declaredTotal === null ? null : BrickMoney::of($this->declaredTotal, $this->currency);
	}


	// ---------------------------------------------------------------- koncept

	public function updateDraft(DraftData $data, DocumentCalculator $calculator): void
	{
		if ($this->direction !== DocumentDirection::Issued) {
			throw new \LogicException('updateDraft jen pro vydaný doklad.');
		}
		$this->assertDraft();
		$this->apply($data);
		$this->numberSeries = $data->numberSeries;
		$this->variableSymbol = self::emptyToNull($data->variableSymbol);
		$this->refreshSupplierSnapshot();
		$this->refreshBankSnapshot();
		$this->recalculate($calculator);
	}


	/**
	 * Úprava vystaveného nezamčeného dokladu: obsah jako u konceptu,
	 * ale číslo, řada a VS zůstávají, datum vystavení smí zůstat jen v období čítače přiděleného čísla.
	 * Snapshot odběratele se bere z kontaktu, banka ze zvoleného účtu; snapshot dodavatele se nemění
	 * (jen refreshSupplier). Nový content_hash; PDF nahradí služba (replacePdf).
	 */
	public function updateIssued(DraftData $data, DocumentCalculator $calculator): void
	{
		$this->assertEditable();
		if ($this->status !== DocumentStatus::Issued) {
			throw new \LogicException('updateIssued jen pro vystavený doklad.');
		}
		if ($data->numberSeries !== null && $data->numberSeries->getId() !== $this->numberSeries?->getId()) {
			throw new DomainError('invoice.edit.immutable_field', ['field' => 'seriesId']);
		}
		$variableSymbol = self::emptyToNull($data->variableSymbol);
		if ($variableSymbol !== null && $variableSymbol !== $this->variableSymbol) {
			throw new DomainError('invoice.edit.immutable_field', ['field' => 'variableSymbol']);
		}
		// převzatý doklad s číslem mimo číselné řady nemá řadu ani čítač – datum vystavení se na období neváže
		if ($this->numberSeries !== null && $this->numberSeries->periodKey($data->issueDate) !== $this->numberSeries->periodKey($this->issueDate)) {
			throw new DomainError('invoice.edit.issue_date_period', ['period' => $this->numberSeries->periodKey($this->issueDate)]);
		}
		if ($data->items === []) {
			throw new DomainError('invoice.issue.no_items');
		}
		$this->apply($data);
		$this->refreshVatSnapshot();
		$this->refreshBankSnapshot();
		$this->recalculate($calculator);
		$this->assertContentValid();
		$this->contentHash = ContentHash::of($this->canonicalData());
	}


	/** společná část updateDraft / updateIssued: kontroly tenantu, hlavička, položky */
	private function apply(DraftData $data): void
	{
		foreach ([$data->contact?->getAccount(), $data->paymentMethod?->getCompany()->getAccount(), $data->bankAccount?->getCompany()->getAccount()] as $account) {
			if ($account !== null && $account->getId() !== $this->company->getAccountId()) {
				throw new DomainError('common.tenant_mismatch');
			}
		}
		foreach ([$data->paymentMethod?->getCompany(), $data->bankAccount?->getCompany(), $data->numberSeries?->getCompany()] as $company) {
			if ($company !== null && $company->getId() !== $this->company->getId()) {
				throw new DomainError('common.tenant_mismatch');
			}
		}
		if ($data->numberSeries !== null && $data->numberSeries->getDocumentType() !== $this->type) {
			throw new DomainError('invoice.series_type_mismatch');
		}

		$this->contact = $data->contact;
		$this->customer = $data->contact?->toSnapshot() ?? $data->customer;
		$this->issueDate = $data->issueDate;
		$this->dueDate = $data->dueDate;
		$this->paymentMethod = $data->paymentMethod;
		$this->bankAccount = $data->bankAccount;
		$this->constantSymbol = self::emptyToNull($data->constantSymbol);
		$this->specificSymbol = self::emptyToNull($data->specificSymbol);
		$this->noteBefore = $data->noteBefore;
		$this->noteFooter = $data->noteFooter;
		if (($data->periodFrom === null) !== ($data->periodTo === null)) {
			throw new DomainError('document.period_incomplete');
		}
		if ($data->periodFrom !== null && $data->periodTo !== null && $data->periodTo < $data->periodFrom) {
			throw new DomainError('document.period_reversed');
		}
		$this->periodFrom = $data->periodFrom;
		$this->periodTo = $data->periodTo;
		$this->taxableSupplyDate = $this->isProforma() ? null : ($data->taxableSupplyDate ?? $this->defaultTaxableSupplyDate());
		$this->vatModeAuto = $data->vatMode === null;
		$this->vatMode = $data->vatMode ?? $this->vatMode;
		$this->exemptionReason = self::emptyToNull($data->exemptionReason);
		if ($this->type === DocumentType::Correction && $data->correctionReason !== null) {
			$this->correctionReason = self::emptyToNull(mb_substr($data->correctionReason, 0, 255));
		}
		$this->rounding = $data->paymentMethod?->getRounding() ?? Rounding::None;
		$this->applyCurrency($data->currency ?? $this->currency, $data->exchangeRate);

		// kategorie: neaktivní smí zůstat, pokud už na dokladu byla
		$current = $this->usedCategories();
		$this->category = $this->checkCategory($data->category, $current);
		foreach ($data->items as $item) {
			$this->checkCategory($item->category, $current);
		}
		$this->items->clear();
		foreach ($data->items as $position => $item) {
			$this->items->add(new DocumentItem($this, $position + 1, $item));
		}
	}


	/**
	 * Měna a kurz (CZK za 1 jednotku): u CZK vždy 1, u cizí měny povinný kladný kurz. Měnu nejde změnit,
	 * když už má doklad platby (jsou v měně dokladu).
	 */
	private function applyCurrency(string $currency, ?BigDecimal $rate): void
	{
		if ($currency !== $this->currency && !$this->payments->isEmpty()) {
			throw new DomainError('document.currency_has_payments');
		}
		if ($currency === 'CZK') {
			$rate = BigDecimal::one();
		} elseif ($rate === null || !$rate->isPositive()) {
			throw new DomainError('document.exchange_rate_missing', ['currency' => $currency]);
		}
		if ($currency !== $this->currency) {
			$this->currency = $currency;
			$this->paidAmount = Money::zero($currency);
		}
		$rate = (string) $rate->toScale(6, RoundingMode::HalfUp);
		if ($rate !== $this->exchangeRate) {
			$this->exchangeRate = $rate;
		}
	}


	public function isForeignCurrency(): bool
	{
		return $this->currency !== 'CZK';
	}


	/** DUZP vystavovaného dokladu: u faktury datum vystavení, výzva k úhradě (není daňový doklad) DUZP nemá */
	/** rozhodný den pro stav DPH dodavatele: DUZP, bez něj (výzva, koncept) datum vystavení */
	public function vatDecisiveDate(): \DateTimeImmutable
	{
		return $this->taxableSupplyDate ?? $this->issueDate;
	}


	/**
	 * Výchozí DUZP: datum vystavení; u plátce s obdobím plnění poslední den období, nejpozději datum
	 * vystavení (§ 21 odst. 3 – vystavení před plněním posouvá DUZP na den vystavení). Výzva DUZP nemá.
	 */
	private function defaultTaxableSupplyDate(): ?\DateTimeImmutable
	{
		if ($this->type === DocumentType::Proforma) {
			return null;
		}
		if ($this->periodTo !== null) {
			$end = min($this->periodTo, $this->issueDate);
			if ($this->company->vatStatusAt($end) === VatStatus::Payer) {
				return $end;
			}
		}
		return $this->issueDate;
	}


	public function isProforma(): bool
	{
		return $this->type === DocumentType::Proforma;
	}


	/** Kontroly před vystavením (volá IssueInvoice před přidělením čísla). */
	public function assertIssuable(): void
	{
		if ($this->direction !== DocumentDirection::Issued) {
			throw new \LogicException('Přijatý doklad se nevystavuje, ale eviduje (record).');
		}
		$this->assertDraft();
		if ($this->numberSeries === null) {
			throw new DomainError('invoice.issue.no_series');
		}
		$this->assertContentValid();
	}


	/** náležitosti obsahu společné pro vystavení i úpravu vystaveného dokladu */
	private function assertContentValid(): void
	{
		if ($this->items->isEmpty()) {
			throw new DomainError('invoice.issue.no_items');
		}
		$customer = $this->contact?->toSnapshot() ?? $this->customer;
		if ($customer->isEmpty()) {
			throw new DomainError('invoice.issue.no_customer');
		}
		if ($this->paymentMethod === null) {
			throw new DomainError('invoice.issue.no_payment_method');
		}
		if ($this->paymentMethod->requiresBankAccount() && $this->bankAccount === null) {
			throw new DomainError('invoice.issue.no_bank_account');
		}
		if ($this->dueDate < $this->issueDate) {
			throw new DomainError('invoice.issue.due_before_issue');
		}
		if ($this->type === DocumentType::Correction) {
			$this->assertCorrectionValid();
		} elseif (!$this->total->toMoney()->isPositive()) {
			throw new DomainError('invoice.issue.total_not_positive');
		}
		$this->assertVatContentValid();
	}


	/**
	 * draft → issued: číslo + VS, snapshoty dodavatele (vč. banky) a odběratele, zmrazení zaokrouhlení,
	 * přepočet součtů a hash obsahu. PDF připojí služba (attachPdf) ve stejné transakci.
	 */
	/** @param \DateTimeImmutable|null $taxableSupplyDate DUZP jinak než datum vystavení (faktura z výzvy u plátce = datum úhrady) */
	public function issue(DocumentNumber $number, ?User $issuedBy, \DateTimeImmutable $now, string $pdfTemplateVersion, DocumentCalculator $calculator, ?\DateTimeImmutable $taxableSupplyDate = null): void
	{
		$this->assertIssuable();
		$paymentMethod = $this->paymentMethod;
		\assert($this->numberSeries !== null && $paymentMethod !== null);
		if ($number->seriesId !== $this->numberSeries->getId()) {
			throw new \LogicException('Číslo nepatří řadě dokladu.');
		}

		$this->number = $number->number;
		$this->variableSymbol ??= $number->variableSymbol;
		if (!preg_match('~^\d{1,' . NumberFormat::MaxVariableSymbolLength . '}$~D', $this->variableSymbol)) {
			throw new DomainError('invoice.variable_symbol_invalid');
		}
		if ($this->contact !== null) {
			$this->customer = $this->contact->toSnapshot();
		}
		if ($taxableSupplyDate !== null && !$this->isProforma()) {
			$this->taxableSupplyDate = $taxableSupplyDate;
		}
		$this->taxableSupplyDate = $this->isProforma() ? null : ($this->taxableSupplyDate ?? $this->defaultTaxableSupplyDate());
		$this->refreshSupplierSnapshot();
		$this->refreshBankSnapshot();
		$this->rounding = $paymentMethod->getRounding();
		$this->recalculate($calculator);
		$this->status = DocumentStatus::Issued;
		$this->issuedAt = $now;
		$this->issuedBy = $issuedBy;
		$this->pdfTemplateVersion = $pdfTemplateVersion;

		$check = $this->subtotal->toMoney()->plus($this->vatTotal->toMoney())->plus($this->roundingAdjustment->toMoney());
		if (!$check->isEqualTo($this->total->toMoney())) {
			throw new \LogicException('Součty dokladu nesouhlasí (subtotal + vat_total + rounding_adjustment ≠ total).');
		}
		$this->contentHash = ContentHash::of($this->canonicalData());
	}


	/**
	 * draft → issued pro doklad převzatý z jiného systému (migrace): původní číslo a VS, DUZP a snapshoty stran
	 * ze zdroje, zaokrouhlení podle zdroje. Součty počítá DocumentCalculator a musí se shodovat s částkou zdroje.
	 * Číselná řada je nepovinná (navázání, pokud číslo odpovídá jejímu formátu). PDF se negeneruje do archivu –
	 * vykreslí se na vyžádání ze snapshotu, původní soubor je v sourceFile.
	 */
	public function issueImported(ImportedIssue $issue, ?User $issuedBy, \DateTimeImmutable $now, string $pdfTemplateVersion, DocumentCalculator $calculator): void
	{
		$this->assertDraft();
		if ($this->items->isEmpty()) {
			throw new DomainError('invoice.issue.no_items');
		}
		if ($issue->customer->isEmpty()) {
			throw new DomainError('invoice.issue.no_customer');
		}
		if ($this->dueDate < $this->issueDate) {
			throw new DomainError('invoice.issue.due_before_issue');
		}
		$number = trim($issue->number);
		if ($number === '' || mb_strlen($number) > 20) {
			throw new DomainError('import.document.number_invalid', ['number' => $number]);
		}
		if (!preg_match('~^\d{1,' . NumberFormat::MaxVariableSymbolLength . '}$~D', $issue->variableSymbol)) {
			throw new DomainError('invoice.variable_symbol_invalid');
		}
		if ($this->numberSeries !== null && !$this->numberSeries->numberFormat()->matchesDate($number, $this->issueDate)) {
			throw new \LogicException('Číslo importovaného dokladu neodpovídá formátu řady.');
		}

		$this->number = $number;
		$this->variableSymbol = $issue->variableSymbol;
		$this->taxableSupplyDate = $issue->taxableSupplyDate ?? $this->issueDate;
		$this->supplier = $issue->supplier;
		$this->supplierRegistryText = '';
		$this->supplierVatPayer = $issue->supplierVatPayer;
		$this->supplierVatStatus = $this->company->vatStatusAt($this->vatDecisiveDate());
		$this->supplierPhone = $issue->supplierPhone;
		$this->supplierBank = $issue->supplierBank;
		$this->customer = $issue->customer;
		$this->rounding = $issue->rounding;
		$this->recalculate($calculator);
		if (!$this->total->toMoney()->isEqualTo($issue->expectedTotal)) {
			throw new DomainError('import.document.total_mismatch', [
				'expected' => (string) $issue->expectedTotal->getAmount(),
				'calculated' => $this->total->getAmount(),
			]);
		}
		if (!$this->total->toMoney()->isPositive()) {
			throw new DomainError('invoice.issue.total_not_positive');
		}
		$this->status = DocumentStatus::Issued;
		$this->issuedAt = $now;
		$this->issuedBy = $issuedBy;
		$this->pdfTemplateVersion = $pdfTemplateVersion;
		$this->import = $issue->import;
		$this->sourceFile = $issue->sourceFile;
		// PDF převzatého dokladu kreslíme my – s logem firmy v okamžiku převzetí
		$this->supplierLogo = $this->company->getLogo();
		$this->supplierLogoSize = $this->company->getLogoSize();
		$this->contentHash = ContentHash::of($this->canonicalData());
		// převzatý doklad už odběratel dostal z původního systému – odeslaný a zamčený
		$this->sentAt = $now;
		$this->lockedAt = $now;
	}


	/** PDF vystaveného dokladu – jen jednou, ve stejné transakci jako vystavení. */
	public function attachPdf(StoredFile $file): void
	{
		if ($this->status !== DocumentStatus::Issued || $this->pdfFile !== null) {
			throw new \LogicException('PDF lze připojit jen jednou k právě vystavenému dokladu.');
		}
		$this->pdfFile = $file;
	}


	/** nové PDF po úpravě vystaveného nezamčeného dokladu (starý soubor zůstává v úložišti) */
	public function replacePdf(StoredFile $file): void
	{
		$this->assertEditable();
		if ($this->status !== DocumentStatus::Issued) {
			throw new \LogicException('PDF lze nahradit jen u vystaveného dokladu.');
		}
		$this->pdfFile = $file;
	}


	/** Obnoví snapshot dodavatele (údaje firmy a účtu) na vystaveném nezamčeném dokladu – jen na výslovnou akci. */
	public function refreshSupplier(): void
	{
		$this->assertEditable();
		if ($this->status !== DocumentStatus::Issued) {
			throw new \LogicException('refreshSupplier jen pro vystavený doklad.');
		}
		$this->refreshSupplierSnapshot();
		$this->refreshBankSnapshot();
		$this->contentHash = ContentHash::of($this->canonicalData());
	}


	// ---------------------------------------------------------------- odeslání a zámek

	/**
	 * Odeslání odběrateli (e-mail, ruční označení, import): první odeslání nastaví sent_at, každé zamkne obsah.
	 * @param \DateTimeImmutable $sentAt kdy bylo odesláno (u ručního označení může být zpětně)
	 */
	public function markSent(\DateTimeImmutable $sentAt, \DateTimeImmutable $now): void
	{
		if ($this->status === DocumentStatus::Draft) {
			throw new DomainError('invoice.send.not_issued');
		}
		if ($sentAt < $this->issueDate) {
			throw new DomainError('invoice.send.before_issue');
		}
		if ($sentAt > $now) {
			throw new DomainError('invoice.send.in_future');
		}
		$this->sentAt ??= $sentAt;
		$this->lockedAt = $now;
	}


	/** Odemknutí pro úpravy – jen zamčený vystavený doklad; historie odeslání zůstává. */
	public function unlock(): void
	{
		if ($this->status !== DocumentStatus::Issued) {
			throw new DomainError('invoice.unlock.not_issued');
		}
		if ($this->lockedAt === null) {
			throw new DomainError('invoice.unlock.not_locked');
		}
		$this->lockedAt = null;
	}


	/**
	 * Smazání vystaveného dokladu: jen nezamčený (neodeslaný) doklad bez plateb.
	 * Číslo se uvolní (number = null, původní v deletedNumber), čítač řady vrátí služba (NumberAllocator::release),
	 * která zároveň ověří, že jde o poslední číslo období. Řádek, položky i PDF zůstávají.
	 * @return string uvolněné číslo
	 */
	public function softDelete(\DateTimeImmutable $now): string
	{
		if ($this->status !== DocumentStatus::Issued) {
			throw new DomainError('invoice.delete.not_issued');
		}
		$this->assertEditable();
		if (!$this->payments->isEmpty() || !$this->paidAmount->toMoney()->isZero()) {
			throw new DomainError('invoice.delete.has_payments');
		}
		$number = $this->number ?? throw new \LogicException('Vystavený doklad bez čísla.');
		$this->deletedNumber = $number;
		$this->number = null;
		$this->deletedAt = $now;
		return $number;
	}


	public function isDeleted(): bool
	{
		return $this->deletedAt !== null;
	}


	public function getDeletedAt(): ?\DateTimeImmutable
	{
		return $this->deletedAt;
	}


	public function getDeletedNumber(): ?string
	{
		return $this->deletedNumber;
	}


	/** zamčený = odeslaný a neodemčený, nebo stornovaný */
	/** zamčený: odeslaný, stornovaný, nebo vyřízená výzva k úhradě (k ní je vystavená faktura) */
	public function isLocked(): bool
	{
		return $this->lockedAt !== null || $this->status === DocumentStatus::Cancelled || $this->settledAt !== null;
	}


	/** koncept nebo vystavený nezamčený doklad */
	public function isEditable(): bool
	{
		return !$this->isLocked();
	}


	/** @throws DocumentNotEditable */
	public function assertEditable(): void
	{
		if ($this->isLocked()) {
			throw DocumentNotEditable::locked($this->status);
		}
	}


	// ---------------------------------------------------------------- po vystavení

	/** issued → cancelled; číslo zůstává, platby musí být smazané */
	/**
	 * Storno vystaveného dokladu bez plateb (číslo zůstává obsazené). Výzva k úhradě není účetní doklad – neruší se
	 * opravným dokladem, jen „zruší“ (stejný stav cancelled) a důvod je nepovinný.
	 */
	public function cancel(string $reason, \DateTimeImmutable $now): void
	{
		if ($this->status !== DocumentStatus::Issued) {
			throw new DomainError($this->isProforma() ? 'proforma.cancel.not_issued' : 'invoice.cancel.not_issued');
		}
		if (trim($reason) === '' && !$this->isProforma()) {
			throw new DomainError('invoice.cancel.reason_required');
		}
		if ($this->settledAt !== null) {
			throw new DomainError('proforma.settled', ['number' => (string) $this->relatedDocument?->getNumber()]);
		}
		if ($this->isProforma() && !$this->paidAmount->toMoney()->isZero()) {
			throw new DomainError('proforma.cancel.has_payments');
		}
		if (!$this->paidAmount->toMoney()->isZero()) {
			throw new DomainError('invoice.cancel.has_payments');
		}
		// daňový doklad plátce, který odběratel dostal (zamčený), se neruší stornem, ale opravným dokladem
		if (!$this->isProforma() && $this->vatMode !== VatMode::None && $this->lockedAt !== null) {
			throw new DomainError('invoice.cancel.use_correction');
		}
		$this->status = DocumentStatus::Cancelled;
		$this->cancelledAt = $now;
		$this->cancelledReason = mb_substr(trim($reason), 0, 255);
	}


	public function recordPayment(
		\DateTimeImmutable $paidOn,
		BrickMoney $amount,
		?BankAccount $bankAccount,
		?PaymentMethod $paymentMethod,
		string $note,
		?User $user,
		?BankTransaction $bankTransaction = null,
		?BrickMoney $nativeAmount = null,
	): Payment {
		if ($this->status !== DocumentStatus::Issued) {
			throw new DomainError('payment.document_not_issued');
		}
		if ($this->settledAt !== null) {
			throw new DomainError('proforma.settled', ['number' => (string) $this->relatedDocument?->getNumber()]);
		}
		if ($bankAccount !== null && $bankAccount->getCompany()->getId() !== $this->company->getId()) {
			throw new DomainError('common.tenant_mismatch');
		}
		if ($paymentMethod !== null && $paymentMethod->getCompany()->getId() !== $this->company->getId()) {
			throw new DomainError('common.tenant_mismatch');
		}
		if ($bankTransaction !== null && $bankTransaction->getBankAccount()->getCompany()->getId() !== $this->company->getId()) {
			throw new DomainError('common.tenant_mismatch');
		}
		// částka v CZK pro daňovou evidenci: u CZK dokladu stejná, jinak skutečně připsaná / přepočtená službou
		$nativeAmount ??= $this->currency === 'CZK'
			? BrickMoney::of($amount->getAmount(), 'CZK')
			: BrickMoney::of($amount->getAmount()->multipliedBy($this->getExchangeRate())->toScale(2, RoundingMode::HalfUp), 'CZK');
		$payment = new Payment($this, $paidOn, $amount, $nativeAmount, $bankAccount, $paymentMethod, $note, $user, $bankTransaction);
		$this->payments->add($payment);
		$this->recalculatePaid();
		return $payment;
	}


	/** platbu z bankovní transakce lze odebrat jen zrušením přiřazení ($unlinkTransaction) */
	public function removePayment(Payment $payment, bool $unlinkTransaction = false): void
	{
		if ($payment->getDocument() !== $this || !$this->payments->contains($payment)) {
			throw new \LogicException('Platba nepatří dokladu.');
		}
		if ($this->status !== DocumentStatus::Issued) {
			throw new DomainError('payment.document_not_issued');
		}
		if ($this->settledAt !== null) {
			throw new DomainError('proforma.settled', ['number' => (string) $this->relatedDocument?->getNumber()]);
		}
		$transaction = $payment->getBankTransaction();
		if ($transaction !== null && !$unlinkTransaction) {
			throw new DomainError('payment.linked_to_transaction');
		}
		$this->payments->removeElement($payment);
		$transaction?->detachPayment($payment);
		$this->recalculatePaid();
	}


	/** zbývá uhradit (nezáporné) */
	public function remainingAmount(): BrickMoney
	{
		$remaining = $this->total->toMoney()->minus($this->paidAmount->toMoney());
		if ($this->total->toMoney()->isNegative()) {
			$remaining = $remaining->negated(); // opravný doklad: zbývá vrátit odběrateli
		}
		return $remaining->isNegative() ? BrickMoney::zero($this->currency) : $remaining;
	}


	public function updateInternalNote(string $note): void
	{
		$this->internalNote = $note;
	}


	/**
	 * Změna kategorií hlavičky a položek – interní členění, jde i na zamčeném a stornovaném dokladu
	 * (obsah dokladu ani content_hash se nemění).
	 * @param array<int, FinanceCategory|null> $itemCategories pozice položky => kategorie (null = podle hlavičky); chybějící pozice se nemění
	 */
	public function changeCategories(?FinanceCategory $category, array $itemCategories): void
	{
		$current = $this->usedCategories();
		$category = $this->checkCategory($category, $current);
		if ($category !== $this->category) {
			$this->category = $category;
		}
		foreach ($this->items as $item) {
			if (array_key_exists($item->getPosition(), $itemCategories)) {
				$item->changeCategory($this->checkCategory($itemCategories[$item->getPosition()], $current));
			}
		}
	}


	/** směr kategorií dokladu: vydaný = příjem, přijatý = výdaj */
	public function categoryDirection(): CategoryDirection
	{
		return $this->direction === DocumentDirection::Received ? CategoryDirection::Expense : CategoryDirection::Income;
	}


	/**
	 * @param list<FinanceCategory> $keep kategorie už přiřazené dokladu (mohou být mezitím neaktivní)
	 * @throws DomainError cizí firma, skupina, neaktivní nebo jiný směr
	 */
	private function checkCategory(?FinanceCategory $category, array $keep): ?FinanceCategory
	{
		if ($category === null) {
			return null;
		}
		if ($category->getCompany()->getId() !== $this->company->getId()) {
			throw new DomainError('common.tenant_mismatch');
		}
		if ($category->isGroup() || (!$category->isAssignable() && !in_array($category, $keep, true))) {
			throw new DomainError('finance_category.not_assignable', ['name' => $category->getPath()]);
		}
		if (!$category->getDirection()->allows($this->categoryDirection())) {
			throw new DomainError('finance_category.direction_mismatch', ['name' => $category->getPath()]);
		}
		return $category;
	}


	/** @return list<FinanceCategory> */
	private function usedCategories(): array
	{
		$used = $this->category !== null ? [$this->category] : [];
		foreach ($this->items as $item) {
			if ($item->getCategory() !== null) {
				$used[] = $item->getCategory();
			}
		}
		return $used;
	}


	public function getCategory(): ?FinanceCategory
	{
		return $this->category;
	}


	/** @param list<string> $tags */
	public function updateTags(array $tags): void
	{
		$clean = [];
		foreach ($tags as $tag) {
			$tag = mb_substr(trim($tag), 0, 50);
			if ($tag !== '' && !in_array($tag, $clean, true)) {
				$clean[] = $tag;
			}
		}
		$this->tags = $clean;
	}


	/** po splatnosti – štítek odvozený z due_date, ne stav */
	public function isOverdue(\DateTimeImmutable $today): bool
	{
		return $this->status === DocumentStatus::Issued
			&& $this->settledAt === null
			&& !$this->paymentStatus->isSettled()
			&& $this->dueDate < $today;
	}


	public function isDraft(): bool
	{
		return $this->status === DocumentStatus::Draft;
	}


	/** @throws DocumentNotEditable */
	public function assertDraft(): void
	{
		if ($this->status !== DocumentStatus::Draft) {
			throw DocumentNotEditable::notDraft($this->status);
		}
	}


	/**
	 * Kanonická data pro content_hash: obsah dokladu a položek bez plateb, interních údajů a updated_at;
	 * částky a množství jako řetězce.
	 * @return array<string, mixed>
	 */
	public function canonicalData(): array
	{
		$items = [];
		foreach ($this->items as $item) {
			$items[] = [
				'position' => $item->getPosition(),
				'name' => $item->getName(),
				'quantity' => (string) $item->getQuantity(),
				'unitCode' => $item->getUnitCode(),
				'unitPrice' => (string) $item->getUnitPrice()->getAmount(),
				'vatRate' => $item->getVatRate() === null ? null : (string) $item->getVatRate(),
				'lineTotal' => (string) $item->getLineTotal()->getAmount(),
				'vatAmount' => $item->getVatAmount() === null ? null : (string) $item->getVatAmount()->getAmount(),
				'lineTotalWithVat' => (string) $item->getLineTotalWithVat()->getAmount(),
			];
		}
		return [
			'companyId' => $this->company->getId(),
			'type' => $this->type->value,
			'number' => $this->number,
			'variableSymbol' => $this->variableSymbol,
			'constantSymbol' => $this->constantSymbol,
			'specificSymbol' => $this->specificSymbol,
			'issueDate' => $this->issueDate->format('Y-m-d'),
			'taxableSupplyDate' => $this->taxableSupplyDate?->format('Y-m-d'),
			'dueDate' => $this->dueDate->format('Y-m-d'),
			'currency' => $this->currency,
			'exchangeRate' => (string) $this->getExchangeRate(),
			'language' => $this->language,
			'rounding' => $this->rounding->value,
			'vatMode' => $this->vatMode->value,
			'reverseCharge' => $this->reverseCharge,
			'exemptionReason' => $this->exemptionReason,
			'subtotal' => $this->subtotal->getAmount(),
			'vatTotal' => $this->vatTotal->getAmount(),
			'roundingAdjustment' => $this->roundingAdjustment->getAmount(),
			'total' => $this->total->getAmount(),
			'nativeTotal' => $this->nativeTotal->getAmount(),
			'supplier' => $this->supplier->toArray() + [
				'registryText' => $this->supplierRegistryText,
				'vatPayer' => $this->supplierVatPayer,
				'phone' => $this->supplierPhone,
				'bank' => $this->supplierBank->toArray(),
			],
			'customer' => $this->customer->toArray(),
			'noteBefore' => $this->noteBefore,
			'noteFooter' => $this->noteFooter,
			'issuedAt' => $this->issuedAt?->format(\DATE_ATOM),
			'pdfTemplateVersion' => $this->pdfTemplateVersion,
			'items' => $items,
		] + ($this->direction === DocumentDirection::Issued && $this->supplierVatStatus !== VatStatus::None ? ['supplierVatStatus' => $this->supplierVatStatus->value] : [])
		+ ($this->direction === DocumentDirection::Issued && !$this->vatSummaries->isEmpty() ? ['vatSummary' => array_map(static fn(DocumentVatSummary $v): array => [
			'rate' => (string) $v->getVatRate()->toScale(2),
			'base' => (string) $v->getBase()->getAmount(),
			'vat' => (string) $v->getVat()->getAmount(),
			'baseNative' => $v->getBaseNative() === null ? null : (string) $v->getBaseNative()->getAmount(),
			'vatNative' => $v->getVatNative() === null ? null : (string) $v->getVatNative()->getAmount(),
		], $this->vatSummaries->getValues())] : [])
		+ ($this->vatTotalNative !== null ? ['vatTotalNative' => $this->vatTotalNative] : [])
		+ ($this->type === DocumentType::Correction ? ['correction' => ['reason' => $this->correctionReason, 'original' => $this->relatedDocument?->getNumber()]] : [])
		+ ($this->periodFrom !== null && $this->periodTo !== null
			? ['period' => ['from' => $this->periodFrom->format('Y-m-d'), 'to' => $this->periodTo->format('Y-m-d')]]
			: []);
	}


	/** odpovídá uložený hash aktuálnímu obsahu? (VerifyDocumentIntegrity); null = koncept bez hashe */
	public function verifyIntegrity(): ?bool
	{
		if ($this->contentHash === null || $this->deletedAt !== null) {
			return null; // koncept bez hashe; smazaný doklad má uvolněné číslo (hash je z doby před smazáním)
		}
		return hash_equals($this->contentHash, ContentHash::of($this->canonicalData()));
	}


	/** stav DPH a DIČ dodavatele k DUZP bez ostatních údajů firmy (úprava vystaveného dokladu – DUZP se mohlo změnit) */
	private function refreshVatSnapshot(): void
	{
		$registration = $this->company->vatRegistrationAt($this->vatDecisiveDate());
		$s = $this->supplier;
		$dic = $registration?->getDic() ?? $s->dic;
		if ($dic !== $s->dic) {
			$this->supplier = new PartySnapshot($s->name, $s->ico, $dic, $s->street, $s->city, $s->zip, $s->country, $s->email);
		}
		$this->supplierVatPayer = $registration?->getStatus() === VatStatus::Payer;
		$this->supplierVatStatus = $registration?->getStatus() ?? VatStatus::None;
	}


	/** Snapshot dodavatele; stav DPH a DIČ podle registrace k rozhodnému dni (DUZP, u výzvy datum vystavení). */
	private function refreshSupplierSnapshot(): void
	{
		$company = $this->company;
		$address = $company->getAddress();
		$registration = $company->vatRegistrationAt($this->vatDecisiveDate());
		$this->supplier = new PartySnapshot(
			$company->getName(),
			$company->getIco(),
			$registration?->getDic() ?? $company->getDic(),
			$address->street,
			$address->city,
			$address->zip,
			$address->country,
			$company->getEmail(),
		);
		$this->supplierRegistryText = $company->getRegistryText();
		$this->supplierLogo = $company->getLogo();
		$this->supplierLogoSize = $company->getLogoSize();
		$this->supplierVatPayer = $registration?->getStatus() === VatStatus::Payer;
		$this->supplierVatStatus = $registration?->getStatus() ?? VatStatus::None;
		$this->supplierPhone = $company->getPhone();
	}


	private function refreshBankSnapshot(): void
	{
		$this->supplierBank = $this->bankAccount?->toSnapshot() ?? new BankSnapshot;
	}


	private function recalculate(DocumentCalculator $calculator): void
	{
		$items = $this->items->getValues();
		$data = array_map(static fn(DocumentItem $i): ItemData => $i->toItemData(), $items);
		if ($this->direction === DocumentDirection::Issued) {
			$data = $this->resolveVat($data, $calculator);
		}
		$result = $calculator->calculate($this->currency, $data, $this->rounding,
			$this->vatMode->hasRates(), $this->pricesIncludeVat, $this->getExchangeRate());
		foreach ($items as $index => $item) {
			$item->applyCalculation($result->lines[$index]);
		}
		$this->subtotal = Money::of($result->subtotal);
		$this->vatTotal = Money::of($result->vatTotal);
		$this->roundingAdjustment = Money::of($result->roundingAdjustment);
		$this->total = Money::of($result->total);
		if ($this->direction === DocumentDirection::Received && $this->reverseCharge) {
			// samovyměření: dodavatel daň neúčtuje – vat_total = daň k přiznání, k úhradě jen základ
			$this->roundingAdjustment = Money::of(BrickMoney::zero($this->currency));
			$this->total = Money::of($result->subtotal);
		}
		$this->nativeTotal = Money::of(BrickMoney::of(
			$this->total->toMoney()->getAmount()->multipliedBy($this->getExchangeRate())->toScale(2, RoundingMode::HalfUp),
			'CZK',
		));
		$native = $this->direction === DocumentDirection::Issued && $result->vatTotalNative !== null ? (string) $result->vatTotalNative->getAmount() : null;
		if ($native !== $this->vatTotalNative) {
			$this->vatTotalNative = $native;
		}
		$this->vatSummaries->clear();
		foreach ($result->vatSummary as $line) {
			$this->vatSummaries->add(new DocumentVatSummary($this, $line));
		}
		$this->recalculatePaid();
	}


	/**
	 * Režim DPH vydaného dokladu podle stavu firmy k DUZP: zadaný režim, pokud ho stav dovoluje, jinak
	 * výchozí; u režimu s DPH nezadaná sazba položky = základní sazba k DUZP (null = položka mimo DPH).
	 * @param list<ItemData> $items
	 * @return list<ItemData>
	 */
	private function resolveVat(array $items, DocumentCalculator $calculator): array
	{
		$day = $this->vatDecisiveDate();
		$status = $this->company->vatStatusAt($day);
		$customer = $this->contact?->toSnapshot() ?? $this->customer;
		$this->vatMode = !$this->vatModeAuto && in_array($this->vatMode, VatMode::allowedFor($status), true)
			? $this->vatMode
			: VatMode::defaultFor($status, $customer->country, $customer->dic);
		if ($this->vatMode !== VatMode::Exempt) {
			$this->exemptionReason = null;
		}
		if (!$this->vatMode->hasRates()) {
			return $items;
		}
		$standard = null;
		foreach ($items as $i => $item) {
			if ($item->defaultVatRate) {
				$standard ??= BigDecimal::of($calculator->vatRates()->at($day)[0]->rate ?? throw new DomainError('invoice.issue.vat_rate_missing'));
				$items[$i] = new ItemData($item->name, $item->quantity, $item->unitCode, $item->unitPrice, $item->category, $standard);
			}
		}
		return $items;
	}


	private function recalculatePaid(): void
	{
		$paid = BrickMoney::zero($this->currency);
		foreach ($this->payments as $payment) {
			$paid = $paid->plus($payment->getAmount());
		}
		$this->paidAmount = Money::of($paid);
		$this->paymentStatus = PaymentStatus::of($paid, $this->total->toMoney());
	}


	private static function emptyToNull(?string $value): ?string
	{
		$value = $value === null ? null : trim($value);
		return $value === '' ? null : $value;
	}


	// ---------------------------------------------------------------- gettery

	public function getId(): int
	{
		return $this->id;
	}


	public function getCompany(): Company
	{
		return $this->company;
	}


	public function getType(): DocumentType
	{
		return $this->type;
	}


	public function getStatus(): DocumentStatus
	{
		return $this->status;
	}


	public function getPaymentStatus(): PaymentStatus
	{
		return $this->paymentStatus;
	}


	public function getNumberSeries(): ?NumberSeries
	{
		return $this->numberSeries;
	}


	public function getNumber(): ?string
	{
		return $this->number;
	}


	public function getVariableSymbol(): ?string
	{
		return $this->variableSymbol;
	}


	public function getConstantSymbol(): ?string
	{
		return $this->constantSymbol;
	}


	public function getSpecificSymbol(): ?string
	{
		return $this->specificSymbol;
	}


	public function getContact(): ?Contact
	{
		return $this->contact;
	}


	public function getIssueDate(): \DateTimeImmutable
	{
		return $this->issueDate;
	}


	public function getTaxableSupplyDate(): ?\DateTimeImmutable
	{
		return $this->taxableSupplyDate;
	}


	public function getPeriodFrom(): ?\DateTimeImmutable
	{
		return $this->periodFrom;
	}


	public function getPeriodTo(): ?\DateTimeImmutable
	{
		return $this->periodTo;
	}


	public function getDueDate(): \DateTimeImmutable
	{
		return $this->dueDate;
	}


	public function getCurrency(): string
	{
		return $this->currency;
	}


	public function getExchangeRate(): BigDecimal
	{
		return BigDecimal::of($this->exchangeRate);
	}


	public function getLanguage(): string
	{
		return $this->language;
	}


	public function getPaymentMethod(): ?PaymentMethod
	{
		return $this->paymentMethod;
	}


	public function getBankAccount(): ?BankAccount
	{
		return $this->bankAccount;
	}


	public function getRounding(): Rounding
	{
		return $this->rounding;
	}


	public function getSupplierVatStatus(): VatStatus
	{
		return $this->supplierVatStatus;
	}


	public function getVatTotalNative(): ?BrickMoney
	{
		return $this->vatTotalNative === null ? null : BrickMoney::of($this->vatTotalNative, 'CZK');
	}


	public function getVatMode(): VatMode
	{
		return $this->vatMode;
	}


	public function isReverseCharge(): bool
	{
		return $this->reverseCharge;
	}


	public function getExemptionReason(): ?string
	{
		return $this->exemptionReason;
	}


	public function getSubtotal(): BrickMoney
	{
		return $this->subtotal->toMoney();
	}


	public function getVatTotal(): BrickMoney
	{
		return $this->vatTotal->toMoney();
	}


	public function getRoundingAdjustment(): BrickMoney
	{
		return $this->roundingAdjustment->toMoney();
	}


	public function getTotal(): BrickMoney
	{
		return $this->total->toMoney();
	}


	public function getNativeTotal(): BrickMoney
	{
		return $this->nativeTotal->toMoney();
	}


	public function getPaidAmount(): BrickMoney
	{
		return $this->paidAmount->toMoney();
	}


	public function getSupplier(): PartySnapshot
	{
		return $this->supplier;
	}


	public function getSupplierRegistryText(): string
	{
		return $this->supplierRegistryText;
	}


	public function isSupplierVatPayer(): bool
	{
		return $this->supplierVatPayer;
	}


	public function getSupplierPhone(): ?string
	{
		return $this->supplierPhone;
	}


	public function getSupplierBank(): BankSnapshot
	{
		return $this->supplierBank;
	}


	public function getCustomer(): PartySnapshot
	{
		return $this->customer;
	}


	public function getNoteBefore(): string
	{
		return $this->noteBefore;
	}


	public function getNoteFooter(): string
	{
		return $this->noteFooter;
	}


	public function getInternalNote(): string
	{
		return $this->internalNote;
	}


	/** @return list<string> */
	public function getTags(): array
	{
		return $this->tags;
	}


	// ---------------------------------------------------------------- výzva k úhradě → faktura

	/**
	 * Výzva je vyřízená fakturou: vazba oběma směry, platby (i s vazbou na bankovní pohyb) přejdou na fakturu se
	 * svým datem úhrady, výzva si zmrazí stav úhrady a uhrazenou částku. Faktura musí být vystavená, ve stejné měně.
	 */
	public function settleWith(self $invoice, \DateTimeImmutable $now): void
	{
		if (!$this->isProforma() || $this->status !== DocumentStatus::Issued || $this->settledAt !== null) {
			throw new DomainError('proforma.already_invoiced');
		}
		if ($invoice->type !== DocumentType::Invoice || $invoice->status !== DocumentStatus::Issued || $invoice->company !== $this->company
			|| $invoice->currency !== $this->currency || $invoice->relatedDocument !== $this) {
			throw new \LogicException('Faktura nepatří výzvě.');
		}
		$this->relatedDocument = $invoice;
		$this->settledAt = $now;
		$this->settledAmount = (string) $this->paidAmount->toMoney()->getAmount();
		foreach ($this->payments->toArray() as $payment) {
			$this->payments->removeElement($payment);
			$payment->moveTo($invoice);
			$invoice->payments->add($payment);
		}
		$invoice->recalculatePaid();
	}


	/**
	 * Storno (smazání) faktury vzniklé z výzvy: platby se vrátí na výzvu, vazba a vyřízení se zruší – výzva je zase
	 * „uhrazená bez faktury“ a fakturu jde vystavit znovu. Stornovaná faktura si odkaz na výzvu nechá.
	 */
	public function reopenFrom(self $invoice): void
	{
		if (!$this->isProforma() || $this->relatedDocument !== $invoice || $invoice->relatedDocument !== $this) {
			throw new \LogicException('Faktura nevznikla z této výzvy.');
		}
		foreach ($invoice->payments->toArray() as $payment) {
			$invoice->payments->removeElement($payment);
			$payment->moveTo($this);
			$this->payments->add($payment);
		}
		$invoice->recalculatePaid();
		$this->relatedDocument = null;
		$this->settledAt = null;
		$this->settledAmount = null;
		$this->recalculatePaid();
	}


	/** koncept z šablony pravidelného dokladu (před uložením; období plnění = období šablony) */
	public function linkRecurring(RecurringDocument $template): void
	{
		if ($this->status !== DocumentStatus::Draft || $template->getCompany() !== $this->company || $this->periodFrom === null) {
			throw new \LogicException('Vazbu na šablonu má jen koncept s obdobím plnění.');
		}
		$this->recurringDocument = $template;
	}


	public function getRecurringDocument(): ?RecurringDocument
	{
		return $this->recurringDocument;
	}


	/** koncept faktury vystavované z výzvy: vazba na výzvu (před vystavením) */
	public function linkProforma(self $proforma): void
	{
		if ($this->type !== DocumentType::Invoice || $this->status !== DocumentStatus::Draft || !$proforma->isProforma()) {
			throw new \LogicException('Vazbu na výzvu má jen koncept faktury.');
		}
		$this->relatedDocument = $proforma;
	}


	/**
	 * Opravný daňový doklad k vystavené faktuře plátce: vazba jednosměrně ODD → faktura.
	 * @throws DomainError correction.original_invalid
	 */
	public function linkCorrection(self $original, string $reason): void
	{
		if ($this->type !== DocumentType::Correction || $this->status !== DocumentStatus::Draft) {
			throw new \LogicException('Vazbu na fakturu má jen koncept opravného dokladu.');
		}
		if ($original->getCompany() !== $this->company || $original->getType() !== DocumentType::Invoice
			|| $original->getStatus() !== DocumentStatus::Issued || $original->getVatMode() === VatMode::None) {
			throw new DomainError('correction.original_invalid');
		}
		$this->relatedDocument = $original;
		$this->correctionReason = self::emptyToNull(mb_substr($reason, 0, 255));
	}


	public function getCorrectionReason(): ?string
	{
		return $this->correctionReason;
	}


	/** faktura vzniklá z výzvy k úhradě (null = běžná faktura) */
	public function getSourceProforma(): ?self
	{
		return $this->type === DocumentType::Invoice && $this->relatedDocument?->isProforma() === true ? $this->relatedDocument : null;
	}


	public function isSettled(): bool
	{
		return $this->settledAt !== null;
	}


	public function getSettledAt(): ?\DateTimeImmutable
	{
		return $this->settledAt;
	}


	public function getSettledAmount(): ?BrickMoney
	{
		return $this->settledAmount === null ? null : BrickMoney::of($this->settledAmount, $this->currency);
	}


	public function getRelatedDocument(): ?self
	{
		return $this->relatedDocument;
	}


	public function getContentHash(): ?string
	{
		return $this->contentHash;
	}


	public function getPdfFile(): ?StoredFile
	{
		return $this->pdfFile;
	}


	public function getSupplierLogo(): ?StoredFile
	{
		return $this->supplierLogo;
	}


	public function getSupplierLogoSize(): LogoSize
	{
		return $this->supplierLogoSize;
	}


	public function getPdfTemplateVersion(): ?string
	{
		return $this->pdfTemplateVersion;
	}


	public function getIssuedAt(): ?\DateTimeImmutable
	{
		return $this->issuedAt;
	}


	public function getIssuedBy(): ?User
	{
		return $this->issuedBy;
	}


	public function getCancelledAt(): ?\DateTimeImmutable
	{
		return $this->cancelledAt;
	}


	public function getCancelledReason(): ?string
	{
		return $this->cancelledReason;
	}


	public function getSentAt(): ?\DateTimeImmutable
	{
		return $this->sentAt;
	}


	public function getLockedAt(): ?\DateTimeImmutable
	{
		return $this->lockedAt;
	}


	public function getCreatedBy(): ?User
	{
		return $this->createdBy;
	}


	public function getImport(): ?DocumentImport
	{
		return $this->import;
	}


	public function isImported(): bool
	{
		return $this->import !== null;
	}


	public function getSourceFile(): ?StoredFile
	{
		return $this->sourceFile;
	}


	/** @return list<DocumentItem> */
	public function getItems(): array
	{
		return $this->items->getValues();
	}


	/** @return list<DocumentVatSummary> */
	public function getVatSummaries(): array
	{
		return $this->vatSummaries->getValues();
	}


	/** @return list<Payment> */
	public function getPayments(): array
	{
		return $this->payments->getValues();
	}
}
