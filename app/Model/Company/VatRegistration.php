<?php

declare(strict_types=1);

namespace App\Model\Company;

use App\Model\Account\User;
use App\Model\Shared\DomainError;
use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Timestamps;
use Doctrine\ORM\Mapping as ORM;


/**
 * Interval registrace firmy k DPH (plátce / identifikovaná osoba) od–do včetně; valid_to null = trvá.
 * Intervaly jedné firmy se nepřekrývají (hlídá Company), mezera = neplátce.
 */
#[ORM\Entity]
#[ORM\Table(name: 'company_vat_registration')]
#[ORM\Index(columns: ['company_id', 'valid_from'])]
class VatRegistration implements HasTimestamps
{
	use Timestamps;

	public const string DicPattern = '~^CZ\d{8,10}$~D';

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: Company::class, inversedBy: 'vatRegistrations')]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Company $company;

	#[ORM\Column(type: 'enum', enumType: VatStatus::class, options: ['values' => ['payer', 'identified']])]
	private VatStatus $status;

	#[ORM\Column(type: 'date_immutable')]
	private \DateTimeImmutable $validFrom;

	#[ORM\Column(type: 'date_immutable', nullable: true)]
	private ?\DateTimeImmutable $validTo;

	#[ORM\Column(type: 'string', length: 14)]
	private string $dic;

	#[ORM\Column(type: 'enum', nullable: true, enumType: TaxPeriod::class, options: ['values' => ['month', 'quarter']])]
	private ?TaxPeriod $taxPeriod;

	#[ORM\Column(type: 'text')]
	private string $note = '';

	#[ORM\ManyToOne(targetEntity: User::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?User $createdBy;


	/** jen přes Company::addVatRegistration (kontrola překryvů) */
	public function __construct(Company $company, VatRegistrationData $data, ?User $createdBy)
	{
		$this->company = $company;
		$this->createdBy = $createdBy;
		$this->apply($data);
	}


	/** @internal Company::updateVatRegistration */
	public function apply(VatRegistrationData $data): void
	{
		if ($data->status === VatStatus::None) {
			throw new \LogicException('Registrace k DPH je jen plátce nebo identifikovaná osoba.');
		}
		$dic = strtoupper(str_replace(' ', '', $data->dic));
		if (!preg_match(self::DicPattern, $dic)) {
			throw new DomainError('vat_registration.dic_invalid');
		}
		if ($data->validTo !== null && $data->validTo < $data->validFrom) {
			throw new DomainError('vat_registration.valid_to_before_from');
		}
		if ($data->status === VatStatus::Payer && $data->taxPeriod === null) {
			throw new DomainError('vat_registration.tax_period_required');
		}
		$this->status = $data->status;
		$this->validFrom = $data->validFrom->setTime(0, 0);
		$this->validTo = $data->validTo?->setTime(0, 0);
		$this->dic = $dic;
		$this->taxPeriod = $data->status === VatStatus::Payer ? $data->taxPeriod : null;
		$this->note = trim($data->note);
	}


	/** @internal Company::endVatRegistration */
	public function end(?\DateTimeImmutable $validTo): void
	{
		if ($validTo !== null && $validTo < $this->validFrom) {
			throw new DomainError('vat_registration.valid_to_before_from');
		}
		$this->validTo = $validTo?->setTime(0, 0);
	}


	public function covers(\DateTimeImmutable $day): bool
	{
		$day = $day->setTime(0, 0);
		return $this->validFrom <= $day && ($this->validTo === null || $day <= $this->validTo);
	}


	public function overlaps(\DateTimeImmutable $from, ?\DateTimeImmutable $to): bool
	{
		return ($to === null || $this->validFrom <= $to) && ($this->validTo === null || $from <= $this->validTo);
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getCompany(): Company
	{
		return $this->company;
	}


	public function getStatus(): VatStatus
	{
		return $this->status;
	}


	public function getValidFrom(): \DateTimeImmutable
	{
		return $this->validFrom;
	}


	public function getValidTo(): ?\DateTimeImmutable
	{
		return $this->validTo;
	}


	public function getDic(): string
	{
		return $this->dic;
	}


	public function getTaxPeriod(): ?TaxPeriod
	{
		return $this->taxPeriod;
	}


	public function getNote(): string
	{
		return $this->note;
	}
}
