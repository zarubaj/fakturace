<?php

declare(strict_types=1);

namespace App\Model\Company;

use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Rounding;
use App\Model\Shared\Timestamps;
use Doctrine\ORM\Mapping as ORM;


/** Způsob úhrady; nese pravidlo zaokrouhlení (převod bez, hotovost na celé Kč) a zobrazení banky / QR v PDF. */
#[ORM\Entity]
#[ORM\Table(name: 'payment_method')]
class PaymentMethod implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: Company::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Company $company;

	#[ORM\Column(type: 'enum', enumType: PaymentMethodCode::class, options: ['values' => ['transfer', 'cash', 'card', 'other']])]
	private PaymentMethodCode $code;

	#[ORM\Column(type: 'string', length: 100)]
	private string $label;

	#[ORM\Column(type: 'enum', enumType: Rounding::class, options: ['values' => ['none', 'whole_currency'], 'default' => 'none'])]
	private Rounding $rounding = Rounding::None;

	#[ORM\Column(type: 'boolean')]
	private bool $showBankDetails;

	#[ORM\Column(type: 'boolean')]
	private bool $showQr;

	#[ORM\Column(type: 'boolean')]
	private bool $isDefault = false;

	#[ORM\Column(type: 'boolean')]
	private bool $active = true;


	public function __construct(Company $company, PaymentMethodData $data)
	{
		$this->company = $company;
		$this->update($data);
	}


	public function update(PaymentMethodData $data): void
	{
		$this->code = $data->code;
		$this->label = $data->label;
		$this->rounding = $data->rounding;
		$this->showBankDetails = $data->showBankDetails;
		$this->showQr = $data->showQr;
		$this->isDefault = $data->isDefault;
		$this->active = $data->active;
	}


	public function unsetDefault(): void
	{
		$this->isDefault = false;
	}


	/** převod vyžaduje bankovní účet na dokladu */
	public function requiresBankAccount(): bool
	{
		return $this->code === PaymentMethodCode::Transfer;
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getCompany(): Company
	{
		return $this->company;
	}


	public function getCode(): PaymentMethodCode
	{
		return $this->code;
	}


	public function getLabel(): string
	{
		return $this->label;
	}


	public function getRounding(): Rounding
	{
		return $this->rounding;
	}


	public function showsBankDetails(): bool
	{
		return $this->showBankDetails;
	}


	public function showsQr(): bool
	{
		return $this->showQr;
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
