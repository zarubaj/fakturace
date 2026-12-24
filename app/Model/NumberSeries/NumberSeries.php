<?php

declare(strict_types=1);

namespace App\Model\NumberSeries;

use App\Model\Company\Company;
use App\Model\Document\DocumentDirection;
use App\Model\Document\DocumentType;
use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Timestamps;
use Doctrine\ORM\Mapping as ORM;


/**
 * Číselná řada – univerzální pro všechny typy dokladů. Řadu s přidělenými čísly nelze smazat ani změnit formát
 * (hlídá aplikační služba přes NumberSeriesCounterStore); lze ji deaktivovat a založit novou.
 */
#[ORM\Entity]
#[ORM\Table(name: 'number_series')]
#[ORM\UniqueConstraint(columns: ['company_id', 'document_type', 'code'])]
class NumberSeries implements HasTimestamps
{
	use Timestamps;

	/** výchozí řada vydaných faktur při založení firmy */
	public const string DefaultInvoiceCode = 'FV';
	public const string DefaultInvoiceFormat = '{YY}11{NNNNNN}';
	public const string DefaultReceivedCode = 'PF';
	public const string DefaultReceivedFormat = '{YY}21{NNNNNN}';
	public const string DefaultProformaCode = 'VU';
	public const string DefaultProformaFormat = '{YY}31{NNNNNN}';
	public const string DefaultCorrectionCode = 'OD';
	public const string DefaultCorrectionFormat = '{YY}41{NNNNNN}';

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: Company::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Company $company;

	#[ORM\Column(type: 'enum', enumType: DocumentType::class, options: ['values' => ['invoice', 'proforma', 'tax_document', 'correction', 'quote', 'order', 'receipt']])]
	private DocumentType $documentType;

	#[ORM\Column(type: 'string', length: 10)]
	private string $code;

	#[ORM\Column(type: 'string', length: 100)]
	private string $name;

	#[ORM\Column(type: 'string', length: 50)]
	private string $format;

	#[ORM\Column(type: 'enum', enumType: ResetPeriod::class, options: ['values' => ['year', 'month', 'never']])]
	private ResetPeriod $resetPeriod;

	#[ORM\Column(type: 'boolean')]
	private bool $isDefault = false;

	#[ORM\Column(type: 'boolean')]
	private bool $active = true;

	/** řada vydaných, nebo přijatých dokladů (přijaté faktury i účtenky sdílí řadu PF) */
	#[ORM\Column(type: 'enum', enumType: DocumentDirection::class, options: ['values' => ['issued', 'received'], 'default' => 'issued'])]
	private DocumentDirection $direction = DocumentDirection::Issued;


	/** @throws InvalidNumberFormat */
	public function __construct(Company $company, DocumentType $documentType, string $code, string $name, string $format, ResetPeriod $resetPeriod, DocumentDirection $direction = DocumentDirection::Issued)
	{
		$this->company = $company;
		$this->documentType = $documentType;
		$this->direction = $direction;
		$this->code = $code;
		$this->name = $name;
		$this->changeFormat($format, $resetPeriod);
	}


	public static function defaultInvoiceSeries(Company $company): self
	{
		$series = new self($company, DocumentType::Invoice, self::DefaultInvoiceCode, 'Faktury vydané', self::DefaultInvoiceFormat, ResetPeriod::Year);
		$series->isDefault = true;
		return $series;
	}


	/** řada výzev k úhradě VU – VS ({YY}31…) se nikdy nepotká s VS faktur ({YY}11…) ani přijatých dokladů */
	public static function defaultProformaSeries(Company $company): self
	{
		$series = new self($company, DocumentType::Proforma, self::DefaultProformaCode, 'Výzvy k úhradě', self::DefaultProformaFormat, ResetPeriod::Year);
		$series->isDefault = true;
		return $series;
	}


	/** řada opravných daňových dokladů OD – VS ({YY}41…) se nepotká s fakturami ani výzvami */
	public static function defaultCorrectionSeries(Company $company): self
	{
		$series = new self($company, DocumentType::Correction, self::DefaultCorrectionCode, 'Opravné daňové doklady', self::DefaultCorrectionFormat, ResetPeriod::Year);
		$series->isDefault = true;
		return $series;
	}


	/** řada přijatých dokladů PF (interní číslo přijaté faktury i účtenky) */
	public static function defaultReceivedSeries(Company $company): self
	{
		$series = new self($company, DocumentType::Invoice, self::DefaultReceivedCode, 'Přijaté doklady', self::DefaultReceivedFormat, ResetPeriod::Year, DocumentDirection::Received);
		$series->isDefault = true;
		return $series;
	}


	public function getDirection(): DocumentDirection
	{
		return $this->direction;
	}


	/** @throws InvalidNumberFormat */
	public function changeFormat(string $format, ResetPeriod $resetPeriod): void
	{
		new NumberFormat($format)->assertSupports($resetPeriod);
		$this->format = $format;
		$this->resetPeriod = $resetPeriod;
	}


	public function rename(string $code, string $name): void
	{
		$this->code = $code;
		$this->name = $name;
	}


	public function setDefault(bool $isDefault): void
	{
		$this->isDefault = $isDefault;
	}


	public function setActive(bool $active): void
	{
		$this->active = $active;
	}


	public function numberFormat(): NumberFormat
	{
		return new NumberFormat($this->format);
	}


	public function periodKey(\DateTimeImmutable $date): string
	{
		return $this->resetPeriod->periodKey($date);
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getCompany(): Company
	{
		return $this->company;
	}


	public function getDocumentType(): DocumentType
	{
		return $this->documentType;
	}


	public function getCode(): string
	{
		return $this->code;
	}


	public function getName(): string
	{
		return $this->name;
	}


	public function getFormat(): string
	{
		return $this->format;
	}


	public function getResetPeriod(): ResetPeriod
	{
		return $this->resetPeriod;
	}


	public function isDefault(): bool
	{
		return $this->isDefault;
	}


	public function isActive(): bool
	{
		return $this->active;
	}
}
