<?php

declare(strict_types=1);

namespace App\Model\Document;

use App\Model\Finance\FinanceCategory;
use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Money;
use App\Model\Shared\Timestamps;
use Brick\Math\BigDecimal;
use Brick\Money\Money as BrickMoney;
use Doctrine\ORM\Mapping as ORM;


/**
 * Položka dokladu. Na zamčeném dokladu neměnná (Document::assertEditable, DocumentImmutabilityListener, trigger v DB)
 * s výjimkou kategorie – interní členění jde měnit vždy (Document::changeCategories).
 */
#[ORM\Entity]
#[ORM\Table(name: 'document_item')]
#[ORM\Index(columns: ['document_id', 'position'])]
class DocumentItem implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: Document::class, inversedBy: 'items')]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Document $document;

	#[ORM\Column(type: 'integer')]
	private int $position;

	#[ORM\Column(type: 'string', length: 255)]
	private string $name;

	#[ORM\Column(type: 'decimal', precision: 12, scale: 3)]
	private string $quantity;

	/** kód jednotky jako text (ne FK) – změna číselníku doklad neovlivní */
	#[ORM\Column(type: 'string', length: 10)]
	private string $unitCode;

	#[ORM\Embedded(class: Money::class, columnPrefix: 'unit_price_')]
	private Money $unitPrice;

	#[ORM\Column(type: 'decimal', precision: 5, scale: 2, nullable: true)]
	private ?string $vatRate = null;

	/** bez DPH */
	#[ORM\Embedded(class: Money::class, columnPrefix: 'line_total_')]
	private Money $lineTotal;

	#[ORM\Column(name: 'vat_amount_amount', type: 'decimal', precision: 15, scale: 2, nullable: true)]
	private ?string $vatAmount = null;

	#[ORM\Column(name: 'vat_amount_currency', type: 'string', length: 3, nullable: true, options: ['fixed' => true])]
	private ?string $vatAmountCurrency = null;

	#[ORM\Embedded(class: Money::class, columnPrefix: 'line_total_with_vat_')]
	private Money $lineTotalWithVat;

	/** null = kategorie hlavičky dokladu */
	#[ORM\ManyToOne(targetEntity: FinanceCategory::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?FinanceCategory $category = null;


	/** nepersistováno: sazba nezadaná na vstupu – plátci se doplní základní sazba k DUZP */
	private bool $defaultVatRate = false;


	public function __construct(Document $document, int $position, ItemData $data)
	{
		$this->defaultVatRate = $data->defaultVatRate;
		$this->document = $document;
		$this->position = $position;
		$this->name = $data->name;
		$this->quantity = (string) $data->quantity->toScale(3);
		$this->unitCode = $data->unitCode;
		$this->unitPrice = Money::of($data->unitPrice);
		$this->category = $data->category;
		$this->vatRate = $data->vatRate === null ? null : (string) $data->vatRate->toScale(2);
		$this->lineTotal = Money::zero($data->unitPrice->getCurrency()->getCurrencyCode());
		$this->lineTotalWithVat = Money::zero($data->unitPrice->getCurrency()->getCurrencyCode());
	}


	/**
	 * @internal výsledek DocumentCalculator. Přepisuje jen změněné hodnoty – nahrazený embeddable objekt
	 * by Doctrine uložila i se stejnou hodnotou (a při vystavení by to zablokoval trigger neměnnosti).
	 */
	public function applyCalculation(LineCalculation $line): void
	{
		if (!$this->lineTotal->equals(Money::of($line->lineTotal))) {
			$this->lineTotal = Money::of($line->lineTotal);
		}
		if (!$this->lineTotalWithVat->equals(Money::of($line->lineTotalWithVat))) {
			$this->lineTotalWithVat = Money::of($line->lineTotalWithVat);
		}
		$vatRate = $line->vatRate === null ? null : (string) $line->vatRate->toScale(2);
		$vatAmount = $line->vatAmount === null ? null : (string) $line->vatAmount->getAmount();
		if ($vatRate !== $this->vatRate) {
			$this->vatRate = $vatRate;
		}
		if ($vatAmount !== $this->vatAmount) {
			$this->vatAmount = $vatAmount;
			$this->vatAmountCurrency = $line->vatAmount?->getCurrency()->getCurrencyCode();
		}
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getDocument(): Document
	{
		return $this->document;
	}


	public function getPosition(): int
	{
		return $this->position;
	}


	public function getName(): string
	{
		return $this->name;
	}


	public function getQuantity(): BigDecimal
	{
		return BigDecimal::of($this->quantity);
	}


	public function getUnitCode(): string
	{
		return $this->unitCode;
	}


	public function getUnitPrice(): BrickMoney
	{
		return $this->unitPrice->toMoney();
	}


	public function getVatRate(): ?BigDecimal
	{
		return $this->vatRate === null ? null : BigDecimal::of($this->vatRate);
	}


	public function getLineTotal(): BrickMoney
	{
		return $this->lineTotal->toMoney();
	}


	public function getVatAmount(): ?BrickMoney
	{
		return $this->vatAmount === null || $this->vatAmountCurrency === null
			? null
			: BrickMoney::of($this->vatAmount, $this->vatAmountCurrency);
	}


	public function getLineTotalWithVat(): BrickMoney
	{
		return $this->lineTotalWithVat->toMoney();
	}


	public function toItemData(): ItemData
	{
		return new ItemData($this->name, $this->getQuantity(), $this->unitCode, $this->getUnitPrice(), $this->category, $this->getVatRate(), $this->defaultVatRate);
	}


	public function getCategory(): ?FinanceCategory
	{
		return $this->category;
	}


	/** @internal Document::changeCategories */
	public function changeCategory(?FinanceCategory $category): void
	{
		if ($category !== $this->category) {
			$this->category = $category;
		}
	}
}
