<?php

declare(strict_types=1);

namespace App\Model\Tax;

use App\Model\Account\User;
use App\Model\Company\Company;
use App\Model\Shared\DomainError;
use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Money;
use App\Model\Shared\Timestamps;
use Brick\Money\Money as BrickMoney;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;


/** Daňový profil roku – jeden na firmu a rok; vstupy uživatele pro výpočet Daňového přehledu. */
#[ORM\Entity]
#[ORM\Table(name: 'tax_year_profile')]
#[ORM\UniqueConstraint(columns: ['company_id', 'year'])]
class TaxYearProfile implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: Company::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Company $company;

	#[ORM\Column(type: 'smallint', options: ['unsigned' => true])]
	private int $year;

	#[ORM\Column(type: 'enum', enumType: ExpenseMethod::class, options: ['values' => ['flat_60'], 'default' => 'flat_60'])]
	private ExpenseMethod $expenseMethod = ExpenseMethod::Flat60;

	#[ORM\Column(type: 'boolean', options: ['default' => true])]
	private bool $applyTaxpayerCredit = true;

	#[ORM\Column(type: 'smallint', options: ['unsigned' => true, 'default' => 0])]
	private int $childrenCount = 0;

	#[ORM\Embedded(class: Money::class, columnPrefix: 'mortgage_interest_')]
	private Money $mortgageInterest;

	#[ORM\Column(name: 'mortgage_contract_before_2021', type: 'boolean', options: ['default' => false])]
	private bool $mortgageContractBefore2021 = false;

	#[ORM\Embedded(class: Money::class, columnPrefix: 'retirement_dps_')]
	private Money $retirementDps;

	#[ORM\Embedded(class: Money::class, columnPrefix: 'retirement_dip_life_')]
	private Money $retirementDipLife;

	/** @var list<string> 12 × main / side / none */
	#[ORM\Column(type: 'json')]
	private array $activityMonths;

	#[ORM\Column(type: 'string', length: 20, nullable: true)]
	private ?string $sideActivityReason = null;

	#[ORM\ManyToOne(targetEntity: User::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?User $updatedBy = null;

	/** @var Collection<int, TaxYearOtherIncome> */
	#[ORM\OneToMany(targetEntity: TaxYearOtherIncome::class, mappedBy: 'profile', cascade: ['persist', 'remove'], orphanRemoval: true)]
	#[ORM\OrderBy(['position' => 'ASC'])]
	private Collection $otherIncomes;


	public function __construct(Company $company, int $year, TaxYearProfileData $data, ?User $updatedBy)
	{
		$this->company = $company;
		$this->year = $year;
		$this->otherIncomes = new ArrayCollection;
		$this->update($data, $updatedBy);
	}


	public function update(TaxYearProfileData $data, ?User $updatedBy): void
	{
		if ($data->activity->has(ActivityType::Side) && $data->sideActivityReason === null) {
			throw new DomainError('tax.side_reason_required');
		}
		$this->expenseMethod = $data->expenseMethod;
		$this->applyTaxpayerCredit = $data->applyTaxpayerCredit;
		$this->childrenCount = $data->childrenCount;
		$this->mortgageInterest = Money::of($data->mortgageInterest);
		$this->mortgageContractBefore2021 = $data->mortgageContractBefore2021;
		$this->retirementDps = Money::of($data->retirementDps);
		$this->retirementDipLife = Money::of($data->retirementDipLife);
		$this->activityMonths = $data->activity->toArray();
		$this->sideActivityReason = $data->activity->has(ActivityType::Side) ? $data->sideActivityReason?->value : null;
		$this->updatedBy = $updatedBy;
		$this->otherIncomes->clear();
		foreach ($data->otherIncomes as $position => $income) {
			$this->otherIncomes->add(new TaxYearOtherIncome($this, $position, $income));
		}
	}


	/** vstup výpočtu: příjmy § 7 a počet započítaných měsíců dodá aplikace */
	public function toInput(int $months, BrickMoney $income): TaxYearInput
	{
		return new TaxYearInput(
			$this->year, $months, $income, $this->expenseMethod, $this->applyTaxpayerCredit, $this->childrenCount,
			$this->getOtherIncomes(), $this->mortgageInterest->toMoney(), $this->mortgageContractBefore2021,
			$this->retirementDps->toMoney(), $this->retirementDipLife->toMoney(), $this->getActivity(),
		);
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getCompany(): Company
	{
		return $this->company;
	}


	public function getYear(): int
	{
		return $this->year;
	}


	public function getExpenseMethod(): ExpenseMethod
	{
		return $this->expenseMethod;
	}


	public function isTaxpayerCreditApplied(): bool
	{
		return $this->applyTaxpayerCredit;
	}


	public function getChildrenCount(): int
	{
		return $this->childrenCount;
	}


	public function getMortgageInterest(): BrickMoney
	{
		return $this->mortgageInterest->toMoney();
	}


	public function isMortgageContractBefore2021(): bool
	{
		return $this->mortgageContractBefore2021;
	}


	public function getRetirementDps(): BrickMoney
	{
		return $this->retirementDps->toMoney();
	}


	public function getRetirementDipLife(): BrickMoney
	{
		return $this->retirementDipLife->toMoney();
	}


	public function getActivity(): ActivityMonths
	{
		return ActivityMonths::fromArray($this->activityMonths);
	}


	public function getSideActivityReason(): ?SideActivityReason
	{
		return $this->sideActivityReason !== null ? SideActivityReason::tryFrom($this->sideActivityReason) : null;
	}


	/** @return list<OtherIncome> */
	public function getOtherIncomes(): array
	{
		return array_values(array_map(static fn(TaxYearOtherIncome $i): OtherIncome => $i->toValue(), $this->otherIncomes->toArray()));
	}


	public function getUpdatedBy(): ?User
	{
		return $this->updatedBy;
	}
}
