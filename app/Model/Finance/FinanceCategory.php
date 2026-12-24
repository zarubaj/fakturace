<?php

declare(strict_types=1);

namespace App\Model\Finance;

use App\Model\Company\Company;
use App\Model\Shared\DomainError;
use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Timestamps;
use Doctrine\ORM\Mapping as ORM;


/**
 * Kategorie příjmů a výdajů (druh + daňový režim). Dvě úrovně: skupina (nejde přiřadit, nese směr a režim)
 * → kategorie; kategorie bez skupiny stojí samostatně. Systémové kategorie (výchozí sada, `code`) nejde smazat
 * ani změnit jejich kód, jen přejmenovat, přesunout do skupiny nebo deaktivovat.
 */
#[ORM\Entity]
#[ORM\Table(name: 'finance_category')]
#[ORM\UniqueConstraint(columns: ['company_id', 'code'])]
#[ORM\Index(columns: ['company_id', 'sort_order'])]
class FinanceCategory implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: Company::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Company $company;

	#[ORM\ManyToOne(targetEntity: FinanceCategory::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
	private ?FinanceCategory $parent = null;

	/** stabilní kód systémové kategorie (services_sale, insurance_social…); vlastní kategorie null */
	#[ORM\Column(type: 'string', length: 50, nullable: true)]
	private ?string $code;

	#[ORM\Column(type: 'string', length: 100)]
	private string $name;

	#[ORM\Column(type: 'enum', enumType: CategoryDirection::class, options: ['values' => ['income', 'expense', 'both']])]
	private CategoryDirection $direction;

	#[ORM\Column(type: 'enum', enumType: TaxTreatment::class, options: ['values' => ['taxable', 'non_taxable', 'personal', 'transfer']])]
	private TaxTreatment $taxTreatment;

	#[ORM\Column(type: 'boolean', options: ['default' => false])]
	private bool $isGroup = false;

	#[ORM\Column(type: 'string', length: 7, nullable: true)]
	private ?string $color = null;

	#[ORM\Column(type: 'integer', options: ['default' => 0])]
	private int $sortOrder = 0;

	#[ORM\Column(type: 'boolean', options: ['default' => true])]
	private bool $active = true;


	public function __construct(Company $company, FinanceCategoryData $data, ?string $code = null)
	{
		$this->company = $company;
		$this->code = $code;
		$this->isGroup = $data->isGroup;
		$this->update($data);
	}


	/** @throws DomainError skupina nejde vnořit, nadřazená musí být skupina stejné firmy */
	public function update(FinanceCategoryData $data): void
	{
		if ($data->isGroup !== $this->isGroup) {
			throw new DomainError('finance_category.kind_immutable');
		}
		$parent = $data->parent;
		if ($parent !== null) {
			if ($this->isGroup) {
				throw new DomainError('finance_category.group_nested');
			}
			if (!$parent->isGroup() || $parent->getCompany() !== $this->company) {
				throw new DomainError('finance_category.parent_not_group');
			}
		}
		$this->parent = $parent;
		$this->name = $data->name;
		// podkategorie dědí směr a daňový režim ze skupiny
		$this->direction = $parent?->getDirection() ?? $data->direction;
		$this->taxTreatment = $parent?->getTaxTreatment() ?? $data->taxTreatment;
		$this->color = $data->color;
		$this->sortOrder = $data->sortOrder;
		$this->active = $data->active;
	}


	/** po změně skupiny: podkategorie převezme směr a režim */
	public function inheritFromParent(): void
	{
		if ($this->parent !== null) {
			$this->direction = $this->parent->getDirection();
			$this->taxTreatment = $this->parent->getTaxTreatment();
		}
	}


	public function deactivate(): void
	{
		$this->active = false;
	}


	/** kategorie jde přiřadit na doklad, položku nebo pohyb (ne skupina, ne neaktivní) */
	public function isAssignable(): bool
	{
		return !$this->isGroup && $this->active && ($this->parent === null || $this->parent->isActive());
	}


	/** „Skupina › Kategorie“ – podkategorie mohou mít stejný název v různých skupinách */
	public function getPath(): string
	{
		return $this->parent !== null ? $this->parent->getName() . ' › ' . $this->name : $this->name;
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getCompany(): Company
	{
		return $this->company;
	}


	public function getParent(): ?self
	{
		return $this->parent;
	}


	public function getCode(): ?string
	{
		return $this->code;
	}


	public function isSystem(): bool
	{
		return $this->code !== null;
	}


	public function getName(): string
	{
		return $this->name;
	}


	public function getDirection(): CategoryDirection
	{
		return $this->direction;
	}


	public function getTaxTreatment(): TaxTreatment
	{
		return $this->taxTreatment;
	}


	public function isGroup(): bool
	{
		return $this->isGroup;
	}


	public function getColor(): ?string
	{
		return $this->color;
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
