<?php

declare(strict_types=1);

namespace App\Model\Tax;

use App\Model\Shared\Money;
use Doctrine\ORM\Mapping as ORM;


/** Položka ostatních příjmů profilu (§ 6 zaměstnání, § 10 ostatní). */
#[ORM\Entity]
#[ORM\Table(name: 'tax_year_other_income')]
class TaxYearOtherIncome
{
	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: TaxYearProfile::class, inversedBy: 'otherIncomes')]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private TaxYearProfile $profile;

	#[ORM\Column(type: 'smallint', options: ['unsigned' => true, 'default' => 0])]
	private int $position;

	#[ORM\Column(type: 'enum', enumType: OtherIncomeKind::class, options: ['values' => ['employment_s6', 'other_s10']])]
	private OtherIncomeKind $kind;

	#[ORM\Column(type: 'string', length: 255)]
	private string $label;

	#[ORM\Embedded(class: Money::class, columnPrefix: 'income_')]
	private Money $income;

	#[ORM\Embedded(class: Money::class, columnPrefix: 'expenses_')]
	private Money $expenses;

	#[ORM\Embedded(class: Money::class, columnPrefix: 'withheld_tax_')]
	private Money $withheldTax;

	#[ORM\Column(type: 'boolean', options: ['default' => false])]
	private bool $actualToDate;


	public function __construct(TaxYearProfile $profile, int $position, OtherIncome $value)
	{
		$this->profile = $profile;
		$this->position = $position;
		$this->kind = $value->kind;
		$this->label = $value->label;
		$this->income = Money::of($value->income);
		$this->expenses = Money::of($value->expenses);
		$this->withheldTax = Money::of($value->withheldTax);
		$this->actualToDate = $value->actualToDate;
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getProfile(): TaxYearProfile
	{
		return $this->profile;
	}


	public function getPosition(): int
	{
		return $this->position;
	}


	public function toValue(): OtherIncome
	{
		return new OtherIncome($this->kind, $this->label, $this->income->toMoney(), $this->expenses->toMoney(), $this->withheldTax->toMoney(), $this->actualToDate);
	}
}
