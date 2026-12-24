<?php

declare(strict_types=1);

namespace App\Model\Payment;

use App\Model\Company\BankAccount;
use App\Model\Finance\CategoryDirection;
use App\Model\Finance\FinanceCategory;
use App\Model\Shared\DomainError;
use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Money;
use App\Model\Shared\Timestamps;
use Brick\Money\Money as BrickMoney;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;


/**
 * Pohyb na bankovním účtu (import výpisu nebo ručně). Částka se znaménkem: příchozí kladná, odchozí záporná.
 * Jedna příchozí transakce může uhradit více dokladů (více Payment), stav párování se přepočítá při každé změně.
 */
#[ORM\Entity]
#[ORM\Table(name: 'bank_transaction')]
#[ORM\UniqueConstraint(columns: ['bank_account_id', 'external_id'])]
#[ORM\Index(columns: ['variable_symbol'])]
#[ORM\Index(columns: ['bank_account_id', 'booked_on'])]
#[ORM\Index(columns: ['bank_account_id', 'match_status'])]
class BankTransaction implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: BankAccount::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private BankAccount $bankAccount;

	#[ORM\Column(type: 'date_immutable')]
	private \DateTimeImmutable $bookedOn;

	#[ORM\Embedded(class: Money::class, columnPrefix: 'amount_')]
	private Money $amount;

	#[ORM\Column(type: 'string', length: 40, nullable: true)]
	private ?string $counterpartyAccount = null;

	#[ORM\Column(type: 'string', length: 4, nullable: true)]
	private ?string $counterpartyBankCode = null;

	#[ORM\Column(type: 'string', length: 255, nullable: true)]
	private ?string $counterpartyName = null;

	#[ORM\Column(type: 'string', length: 10, nullable: true)]
	private ?string $variableSymbol = null;

	#[ORM\Column(type: 'string', length: 10, nullable: true)]
	private ?string $constantSymbol = null;

	#[ORM\Column(type: 'string', length: 10, nullable: true)]
	private ?string $specificSymbol = null;

	#[ORM\Column(type: 'text', nullable: true)]
	private ?string $message = null;

	#[ORM\Column(type: 'string', length: 100)]
	private string $externalId;

	#[ORM\Column(type: 'enum', enumType: TransactionSource::class, options: ['values' => ['import', 'manual']])]
	private TransactionSource $source;

	/** @var array<string, mixed> */
	#[ORM\Column(type: 'json')]
	private array $rawData = [];

	#[ORM\ManyToOne(targetEntity: BankStatementImport::class)]
	#[ORM\JoinColumn(name: 'import_batch_id', nullable: true, onDelete: 'SET NULL')]
	private ?BankStatementImport $importBatch = null;

	#[ORM\Column(type: 'enum', enumType: MatchStatus::class, options: [
		'values' => ['unmatched', 'partial', 'matched', 'ignored', 'categorized'], 'default' => 'unmatched',
	])]
	private MatchStatus $matchStatus = MatchStatus::Unmatched;

	/** zařazení pohybu bez dokladu (osobní výběr, daň, pojistné, převod…) */
	#[ORM\ManyToOne(targetEntity: FinanceCategory::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?FinanceCategory $category = null;

	/** pravidlo, které pohyb zařadilo (null = ručně) */
	#[ORM\ManyToOne(targetEntity: PaymentRule::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?PaymentRule $paymentRule = null;

	#[ORM\Column(type: 'string', length: 255, nullable: true)]
	private ?string $note = null;

	/** protipohyb převodu mezi vlastními účty */
	#[ORM\ManyToOne(targetEntity: BankTransaction::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?BankTransaction $counterpartTransaction = null;

	/** @var Collection<int, Payment> */
	#[ORM\OneToMany(targetEntity: Payment::class, mappedBy: 'bankTransaction')]
	private Collection $payments;


	public function __construct(BankAccount $bankAccount, \DateTimeImmutable $bookedOn, Money $amount, string $externalId, TransactionSource $source)
	{
		if ($amount->getCurrency() !== $bankAccount->getCurrency()) {
			throw new DomainError('bank.currency_mismatch', ['currency' => $bankAccount->getCurrency()]);
		}
		$this->bankAccount = $bankAccount;
		$this->bookedOn = $bookedOn;
		$this->amount = $amount;
		$this->externalId = $externalId;
		$this->source = $source;
		$this->payments = new ArrayCollection;
		$this->refreshMatchStatus();
	}


	/** @param array<string, mixed> $rawData */
	public function describe(
		?string $counterpartyAccount,
		?string $counterpartyBankCode,
		?string $counterpartyName,
		?string $variableSymbol,
		?string $constantSymbol,
		?string $specificSymbol,
		?string $message,
		array $rawData,
		?BankStatementImport $importBatch,
	): void {
		$this->counterpartyAccount = $counterpartyAccount;
		$this->counterpartyBankCode = $counterpartyBankCode;
		$this->counterpartyName = $counterpartyName === null ? null : mb_substr($counterpartyName, 0, 255);
		$this->variableSymbol = $variableSymbol;
		$this->constantSymbol = $constantSymbol;
		$this->specificSymbol = $specificSymbol;
		$this->message = $message;
		$this->rawData = $rawData;
		$this->importBatch = $importBatch;
	}


	public function isIncoming(): bool
	{
		return $this->amount->toMoney()->isPositive();
	}


	/** součet přiřazených plateb */
	public function assignedAmount(): BrickMoney
	{
		$sum = BrickMoney::zero($this->amount->getCurrency());
		foreach ($this->payments as $payment) {
			$sum = $sum->plus($payment->amountIn($this->amount->getCurrency())->abs()); // vrácení k ODD je záporné
		}
		return $sum;
	}


	/** absolutní částka pohybu (příchozí i odchozí kladně) */
	public function absoluteAmount(): BrickMoney
	{
		return $this->amount->toMoney()->abs();
	}


	/** zbývá přiřadit k dokladům (kladně u příchozí i odchozí platby, nezáporné) */
	public function unassignedAmount(): BrickMoney
	{
		$rest = $this->absoluteAmount()->minus($this->assignedAmount());
		return $rest->isNegative() ? BrickMoney::zero($this->amount->getCurrency()) : $rest;
	}


	/**
	 * kontrola před vytvořením platby z transakce (volá Payment): příchozí platba hradí vydaný doklad,
	 * odchozí přijatý doklad nebo vrací peníze k opravnému daňovému dokladu ($refund, platba je záporná)
	 */
	public function assertAssignable(BrickMoney $amount, bool $receivedDocument = false, bool $refund = false): void
	{
		if ($refund && $this->isIncoming()) {
			throw new DomainError('bank.assign.incoming_refund');
		}
		if (!$refund && $this->isIncoming() === $receivedDocument) {
			throw new DomainError($receivedDocument ? 'bank.assign.incoming_received' : 'bank.assign.outgoing');
		}
		$amount = $amount->abs();
		if ($this->matchStatus === MatchStatus::Categorized) {
			throw new DomainError('bank.assign.categorized');
		}
		if ($this->matchStatus === MatchStatus::Ignored) {
			throw new DomainError('bank.assign.ignored');
		}
		if ($amount->getCurrency()->getCurrencyCode() !== $this->amount->getCurrency()) {
			throw new DomainError('bank.assign.currency_mismatch', ['currency' => $this->amount->getCurrency()]);
		}
		if ($amount->isGreaterThan($this->unassignedAmount())) {
			throw new DomainError('bank.assign.exceeds_transaction', ['amount' => (string) $this->unassignedAmount()->getAmount()]);
		}
	}


	/** @internal volá Payment při vzniku platby z transakce */
	public function attachPayment(Payment $payment): void
	{
		if (!$this->payments->contains($payment)) {
			$this->payments->add($payment);
		}
		$this->refreshMatchStatus();
	}


	/** @internal volá Document::removePayment */
	public function detachPayment(Payment $payment): void
	{
		$this->payments->removeElement($payment);
		$this->refreshMatchStatus();
	}


	public function ignore(bool $ignored): void
	{
		if ($ignored && !$this->payments->isEmpty()) {
			throw new DomainError('bank.ignore.has_payments');
		}
		if ($ignored) {
			$this->category = null;
			$this->paymentRule = null;
			$this->counterpartTransaction = null;
		}
		$this->matchStatus = $ignored ? MatchStatus::Ignored : MatchStatus::Unmatched;
		$this->refreshMatchStatus();
	}


	/**
	 * Zařazení pohybu bez dokladu do kategorie (null = zrušit zařazení). Pohyb s přiřazenými doklady zařadit nejde.
	 * @throws DomainError
	 */
	public function categorize(?FinanceCategory $category, ?string $note = null, ?PaymentRule $rule = null): void
	{
		if ($category === null) {
			$this->category = null;
			$this->paymentRule = null;
			$this->note = null;
			$this->counterpartTransaction = null;
			if ($this->matchStatus === MatchStatus::Categorized) {
				$this->matchStatus = MatchStatus::Unmatched;
			}
			$this->refreshMatchStatus();
			return;
		}
		if (!$this->payments->isEmpty()) {
			throw new DomainError('bank.categorize.has_payments');
		}
		if ($category->getCompany() !== $this->bankAccount->getCompany()) {
			throw new DomainError('common.tenant_mismatch');
		}
		if (!$category->isAssignable() && $category !== $this->category) {
			throw new DomainError('finance_category.not_assignable', ['name' => $category->getPath()]);
		}
		if (!$category->getDirection()->allows($this->isIncoming() ? CategoryDirection::Income : CategoryDirection::Expense)) {
			throw new DomainError('finance_category.direction_mismatch', ['name' => $category->getPath()]);
		}
		$this->category = $category;
		$this->paymentRule = $rule;
		$this->note = $note === null || trim($note) === '' ? null : mb_substr(trim($note), 0, 255);
		$this->matchStatus = MatchStatus::Categorized;
	}


	/** převod mezi vlastními účty: vzájemné propojení s protipohybem */
	public function linkCounterpart(BankTransaction $other): void
	{
		if ($other === $this || $other->getBankAccount()->getCompany() !== $this->bankAccount->getCompany()) {
			throw new DomainError('common.tenant_mismatch');
		}
		$this->counterpartTransaction = $other;
	}


	public function getCategory(): ?FinanceCategory
	{
		return $this->category;
	}


	public function getPaymentRule(): ?PaymentRule
	{
		return $this->paymentRule;
	}


	public function getNote(): ?string
	{
		return $this->note;
	}


	public function getCounterpartTransaction(): ?BankTransaction
	{
		return $this->counterpartTransaction;
	}


	private function refreshMatchStatus(): void
	{
		if ($this->matchStatus === MatchStatus::Categorized && $this->payments->isEmpty()) {
			return;
		}
		if ($this->payments->isEmpty()) {
			if ($this->matchStatus !== MatchStatus::Ignored && $this->matchStatus !== MatchStatus::Categorized) {
				$this->matchStatus = MatchStatus::Unmatched;
			}
			return;
		}
		$this->matchStatus = $this->unassignedAmount()->isZero() ? MatchStatus::Matched : MatchStatus::Partial;
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getBankAccount(): BankAccount
	{
		return $this->bankAccount;
	}


	public function getBookedOn(): \DateTimeImmutable
	{
		return $this->bookedOn;
	}


	public function getAmount(): BrickMoney
	{
		return $this->amount->toMoney();
	}


	public function getCounterpartyAccount(): ?string
	{
		return $this->counterpartyAccount;
	}


	public function getCounterpartyBankCode(): ?string
	{
		return $this->counterpartyBankCode;
	}


	public function getCounterpartyName(): ?string
	{
		return $this->counterpartyName;
	}


	public function getVariableSymbol(): ?string
	{
		return $this->variableSymbol;
	}


	public function getConstantSymbol(): ?string
	{
		return $this->constantSymbol;
	}


	public function getSpecificSymbol(): ?string
	{
		return $this->specificSymbol;
	}


	public function getMessage(): ?string
	{
		return $this->message;
	}


	public function getExternalId(): string
	{
		return $this->externalId;
	}


	public function getSource(): TransactionSource
	{
		return $this->source;
	}


	/** @return array<string, mixed> */
	public function getRawData(): array
	{
		return $this->rawData;
	}


	public function getImportBatch(): ?BankStatementImport
	{
		return $this->importBatch;
	}


	public function getMatchStatus(): MatchStatus
	{
		return $this->matchStatus;
	}


	/** @return list<Payment> */
	public function getPayments(): array
	{
		return array_values($this->payments->toArray());
	}
}
