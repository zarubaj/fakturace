<?php

declare(strict_types=1);

namespace App\Model\Document;

use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Money;
use App\Model\Shared\Timestamps;
use Brick\Math\BigDecimal;
use Doctrine\ORM\Mapping as ORM;


/** Souhrn DPH po sazbách – u dokladu bez DPH prázdný; u cizí měny i v Kč. */
#[ORM\Entity]
#[ORM\Table(name: 'document_vat_summary')]
class DocumentVatSummary implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: Document::class, inversedBy: 'vatSummaries')]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Document $document;

	#[ORM\Column(type: 'decimal', precision: 5, scale: 2)]
	private string $vatRate;

	#[ORM\Embedded(class: Money::class, columnPrefix: 'base_')]
	private Money $base;

	#[ORM\Embedded(class: Money::class, columnPrefix: 'vat_')]
	private Money $vat;

	/** základ a daň v Kč u dokladu v cizí měně */
	#[ORM\Column(type: 'decimal', precision: 15, scale: 2, nullable: true)]
	private ?string $baseNative;

	#[ORM\Column(type: 'decimal', precision: 15, scale: 2, nullable: true)]
	private ?string $vatNative;


	public function __construct(Document $document, VatSummaryLine $line)
	{
		$this->document = $document;
		$this->vatRate = (string) $line->vatRate->toScale(2);
		$this->base = Money::of($line->base);
		$this->vat = Money::of($line->vat);
		$this->baseNative = $line->baseNative === null ? null : (string) $line->baseNative->getAmount();
		$this->vatNative = $line->vatNative === null ? null : (string) $line->vatNative->getAmount();
	}


	public function getBaseNative(): ?\Brick\Money\Money
	{
		return $this->baseNative === null ? null : \Brick\Money\Money::of($this->baseNative, 'CZK');
	}


	public function getVatNative(): ?\Brick\Money\Money
	{
		return $this->vatNative === null ? null : \Brick\Money\Money::of($this->vatNative, 'CZK');
	}


	public function getDocument(): Document
	{
		return $this->document;
	}


	public function getVatRate(): BigDecimal
	{
		return BigDecimal::of($this->vatRate);
	}


	public function getBase(): \Brick\Money\Money
	{
		return $this->base->toMoney();
	}


	public function getVat(): \Brick\Money\Money
	{
		return $this->vat->toMoney();
	}
}
