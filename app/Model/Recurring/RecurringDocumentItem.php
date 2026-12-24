<?php

declare(strict_types=1);

namespace App\Model\Recurring;

use App\Model\Finance\FinanceCategory;
use Brick\Math\BigDecimal;
use Doctrine\ORM\Mapping as ORM;


#[ORM\Entity]
#[ORM\Table(name: 'recurring_document_item')]
class RecurringDocumentItem
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: RecurringDocument::class, inversedBy: 'items')]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private RecurringDocument $recurringDocument;

	#[ORM\Column(type: 'smallint', options: ['unsigned' => true])]
	private int $position;

	#[ORM\Column(type: 'string', length: 255)]
	private string $name;

	#[ORM\Column(type: 'decimal', precision: 12, scale: 3)]
	private string $quantity;

	#[ORM\Column(type: 'string', length: 10)]
	private string $unitCode;

	#[ORM\Column(type: 'decimal', precision: 15, scale: 2)]
	private string $unitPrice;

	#[ORM\ManyToOne(targetEntity: FinanceCategory::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?FinanceCategory $category;

	/** sazba DPH („21“, „none“ = mimo DPH, NULL = základní sazba k DUZP) */
	#[ORM\Column(type: 'string', length: 4, nullable: true)]
	private ?string $vatRate = null;


	public function __construct(RecurringDocument $recurringDocument, int $position, RecurringItemData $data)
	{
		$this->recurringDocument = $recurringDocument;
		$this->position = $position;
		$this->name = $data->name;
		$this->quantity = (string) $data->quantity->toScale(3);
		$this->unitCode = $data->unitCode;
		$this->unitPrice = (string) $data->unitPrice->toScale(2);
		$this->category = $data->category;
		$this->vatRate = $data->vatRate;
	}


	public function getVatRate(): ?string
	{
		return $this->vatRate;
	}


	public function getId(): int
	{
		return $this->id;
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


	public function getUnitPrice(): BigDecimal
	{
		return BigDecimal::of($this->unitPrice);
	}


	public function getCategory(): ?FinanceCategory
	{
		return $this->category;
	}
}
