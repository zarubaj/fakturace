<?php

declare(strict_types=1);

namespace App\Model\Payment;

use App\Model\Bank\AccountNumber;
use App\Model\Company\BankAccount;
use App\Model\Company\Company;
use App\Model\Finance\CategoryDirection;
use App\Model\Finance\FinanceCategory;
use App\Model\Shared\DomainError;
use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Timestamps;
use Brick\Math\BigDecimal;
use Doctrine\ORM\Mapping as ORM;


/**
 * Pravidlo plateb: podmínky na bankovní pohyb a akce „zařadit do kategorie“. Všechny vyplněné
 * podmínky musí platit; pravidla se zkouší podle priority (menší dřív) na nespárované pohyby bez dokladu.
 */
#[ORM\Entity]
#[ORM\Table(name: 'payment_rule')]
#[ORM\Index(columns: ['company_id', 'active', 'priority'])]
class PaymentRule implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: Company::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Company $company;

	#[ORM\Column(type: 'string', length: 100)]
	private string $name;

	#[ORM\Column(type: 'integer', options: ['default' => 0])]
	private int $priority = 0;

	#[ORM\Column(type: 'enum', enumType: PaymentRuleDirection::class, options: ['values' => ['in', 'out', 'any'], 'default' => 'any'])]
	private PaymentRuleDirection $direction;

	#[ORM\ManyToOne(targetEntity: BankAccount::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
	private ?BankAccount $bankAccount;

	#[ORM\Column(type: 'string', length: 40, nullable: true)]
	private ?string $counterpartyAccount;

	#[ORM\Column(type: 'string', length: 4, nullable: true, options: ['fixed' => true])]
	private ?string $counterpartyBankCode;

	#[ORM\Column(type: 'string', length: 10, nullable: true)]
	private ?string $variableSymbol;

	#[ORM\Column(type: 'string', length: 10, nullable: true)]
	private ?string $specificSymbol;

	#[ORM\Column(type: 'string', length: 10, nullable: true)]
	private ?string $constantSymbol;

	#[ORM\Column(type: 'string', length: 100, nullable: true)]
	private ?string $messageContains;

	#[ORM\Column(type: 'decimal', precision: 15, scale: 2, nullable: true)]
	private ?string $amountFrom;

	#[ORM\Column(type: 'decimal', precision: 15, scale: 2, nullable: true)]
	private ?string $amountTo;

	#[ORM\ManyToOne(targetEntity: FinanceCategory::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
	private FinanceCategory $category;

	#[ORM\Column(type: 'string', length: 255, options: ['default' => ''])]
	private string $note;

	#[ORM\Column(type: 'boolean', options: ['default' => true])]
	private bool $active;

	#[ORM\Column(type: 'datetime_immutable', nullable: true)]
	private ?\DateTimeImmutable $lastAppliedAt = null;

	#[ORM\Column(type: 'integer', options: ['default' => 0, 'unsigned' => true])]
	private int $appliedCount = 0;


	public function __construct(Company $company, PaymentRuleData $data)
	{
		$this->company = $company;
		$this->apply($data, null);
	}


	/** @throws DomainError kategorie / účet jiné firmy, pravidlo bez podmínky, nevhodná kategorie */
	public function update(PaymentRuleData $data): void
	{
		$this->apply($data, $this->category);
	}


	/** @param FinanceCategory|null $current dosavadní kategorie – smí zůstat, i když je mezitím neaktivní */
	private function apply(PaymentRuleData $data, ?FinanceCategory $current): void
	{
		if ($data->category->getCompany() !== $this->company || ($data->bankAccount !== null && $data->bankAccount->getCompany() !== $this->company)) {
			throw new DomainError('common.tenant_mismatch');
		}
		if (!$data->category->isAssignable() && $data->category !== $current) {
			throw new DomainError('finance_category.not_assignable', ['name' => $data->category->getPath()]);
		}
		$categoryDirection = $data->category->getDirection();
		if (($data->direction === PaymentRuleDirection::In && !$categoryDirection->allows(CategoryDirection::Income))
			|| ($data->direction === PaymentRuleDirection::Out && !$categoryDirection->allows(CategoryDirection::Expense))) {
			throw new DomainError('payment_rule.direction_mismatch', ['name' => $data->category->getPath()]);
		}
		$conditions = [$data->bankAccount, $data->counterpartyAccount, $data->counterpartyBankCode, $data->variableSymbol,
			$data->specificSymbol, $data->constantSymbol, $data->messageContains, $data->amountFrom, $data->amountTo];
		if (array_filter($conditions, static fn($c) => $c !== null && $c !== '') === []) {
			throw new DomainError('payment_rule.no_condition');
		}
		if ($data->amountFrom !== null && $data->amountTo !== null && $data->amountFrom->isGreaterThan($data->amountTo)) {
			throw new DomainError('payment_rule.amount_range');
		}
		$this->name = $data->name;
		$this->category = $data->category;
		$this->direction = $data->direction;
		$this->bankAccount = $data->bankAccount;
		$this->counterpartyAccount = self::clean($data->counterpartyAccount);
		$this->counterpartyBankCode = self::clean($data->counterpartyBankCode);
		$this->variableSymbol = self::clean($data->variableSymbol);
		$this->specificSymbol = self::clean($data->specificSymbol);
		$this->constantSymbol = self::clean($data->constantSymbol);
		$this->messageContains = self::clean($data->messageContains);
		$this->amountFrom = $data->amountFrom === null ? null : (string) $data->amountFrom->toScale(2);
		$this->amountTo = $data->amountTo === null ? null : (string) $data->amountTo->toScale(2);
		$this->note = $data->note;
		$this->priority = $data->priority;
		$this->active = $data->active;
	}


	/** všechny vyplněné podmínky platí */
	public function matches(BankTransaction $t): bool
	{
		$incoming = $t->isIncoming();
		if (($this->direction === PaymentRuleDirection::In && !$incoming) || ($this->direction === PaymentRuleDirection::Out && $incoming)) {
			return false;
		}
		if ($this->bankAccount !== null && $this->bankAccount !== $t->getBankAccount()) {
			return false;
		}
		if ($this->counterpartyBankCode !== null && $this->counterpartyBankCode !== $t->getCounterpartyBankCode()) {
			return false;
		}
		if ($this->counterpartyAccount !== null && !self::accountMatches($this->counterpartyAccount, $t->getCounterpartyAccount())) {
			return false;
		}
		foreach ([[$this->variableSymbol, $t->getVariableSymbol()], [$this->specificSymbol, $t->getSpecificSymbol()], [$this->constantSymbol, $t->getConstantSymbol()]] as [$expected, $actual]) {
			if ($expected !== null && ltrim($expected, '0') !== ltrim((string) $actual, '0')) {
				return false;
			}
		}
		if ($this->messageContains !== null) {
			$haystack = self::fold(($t->getMessage() ?? '') . ' ' . ($t->getCounterpartyName() ?? ''));
			if (!str_contains($haystack, self::fold($this->messageContains))) {
				return false;
			}
		}
		$amount = $t->absoluteAmount()->getAmount();
		if ($this->amountFrom !== null && $amount->isLessThan(BigDecimal::of($this->amountFrom))) {
			return false;
		}
		if ($this->amountTo !== null && $amount->isGreaterThan(BigDecimal::of($this->amountTo))) {
			return false;
		}
		return true;
	}


	public function markApplied(\DateTimeImmutable $now): void
	{
		$this->appliedCount++;
		$this->lastAppliedAt = $now;
	}


	/** číslo účtu bez úvodních nul; „*“ v pravidle = libovolné znaky */
	private static function accountMatches(string $pattern, ?string $account): bool
	{
		if ($account === null) {
			return false;
		}
		$normalized = AccountNumber::parse($account)?->account() ?? $account;
		if (!str_contains($pattern, '*')) {
			return (AccountNumber::parse($pattern)?->account() ?? $pattern) === $normalized;
		}
		$regex = '~^' . str_replace('\\*', '.*', preg_quote($pattern, '~')) . '$~D';
		return (bool) preg_match($regex, $normalized) || (bool) preg_match($regex, $account);
	}


	private static function fold(string $text): string
	{
		$ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
		return mb_strtolower($ascii === false ? $text : $ascii);
	}


	private static function clean(?string $value): ?string
	{
		$value = $value === null ? null : trim($value);
		return $value === '' ? null : $value;
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getCompany(): Company
	{
		return $this->company;
	}


	public function getName(): string
	{
		return $this->name;
	}


	public function getPriority(): int
	{
		return $this->priority;
	}


	public function getDirection(): PaymentRuleDirection
	{
		return $this->direction;
	}


	public function getBankAccount(): ?BankAccount
	{
		return $this->bankAccount;
	}


	public function getCounterpartyAccount(): ?string
	{
		return $this->counterpartyAccount;
	}


	public function getCounterpartyBankCode(): ?string
	{
		return $this->counterpartyBankCode;
	}


	public function getVariableSymbol(): ?string
	{
		return $this->variableSymbol;
	}


	public function getSpecificSymbol(): ?string
	{
		return $this->specificSymbol;
	}


	public function getConstantSymbol(): ?string
	{
		return $this->constantSymbol;
	}


	public function getMessageContains(): ?string
	{
		return $this->messageContains;
	}


	public function getAmountFrom(): ?string
	{
		return $this->amountFrom;
	}


	public function getAmountTo(): ?string
	{
		return $this->amountTo;
	}


	public function getCategory(): FinanceCategory
	{
		return $this->category;
	}


	public function getNote(): string
	{
		return $this->note;
	}


	public function isActive(): bool
	{
		return $this->active;
	}


	public function getLastAppliedAt(): ?\DateTimeImmutable
	{
		return $this->lastAppliedAt;
	}


	public function getAppliedCount(): int
	{
		return $this->appliedCount;
	}
}
