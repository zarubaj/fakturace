<?php

declare(strict_types=1);

namespace App\Model\Company;

use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Timestamps;
use Doctrine\ORM\Mapping as ORM;


/** Měrná jednotka z číselníku firmy; na položku dokladu se kopíruje jako text (unit_code). */
#[ORM\Entity]
#[ORM\Table(name: 'unit')]
#[ORM\UniqueConstraint(columns: ['company_id', 'code'])]
class Unit implements HasTimestamps
{
	use Timestamps;

	/** výchozí sada při založení firmy: kód => popis */
	public const array Defaults = ['-' => '–', 'ks' => 'ks', 'h' => 'h', 'měs.' => 'měs.', 'rok' => 'rok'];

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: Company::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Company $company;

	#[ORM\Column(type: 'string', length: 10)]
	private string $code;

	#[ORM\Column(type: 'string', length: 50)]
	private string $label;

	#[ORM\Column(type: 'integer')]
	private int $sortOrder;

	#[ORM\Column(type: 'boolean')]
	private bool $active = true;


	public function __construct(Company $company, string $code, string $label, int $sortOrder = 0)
	{
		$this->company = $company;
		$this->code = $code;
		$this->label = $label;
		$this->sortOrder = $sortOrder;
	}


	public function update(string $code, string $label, int $sortOrder, bool $active): void
	{
		$this->code = $code;
		$this->label = $label;
		$this->sortOrder = $sortOrder;
		$this->active = $active;
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getCompany(): Company
	{
		return $this->company;
	}


	public function getCode(): string
	{
		return $this->code;
	}


	public function getLabel(): string
	{
		return $this->label;
	}


	public function getSortOrder(): int
	{
		return $this->sortOrder;
	}


	public function isActive(): bool
	{
		return $this->active;
	}
}
