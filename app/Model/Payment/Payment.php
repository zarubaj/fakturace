<?php

declare(strict_types=1);

namespace App\Model\Payment;

use App\Model\Account\User;
use App\Model\Company\BankAccount;
use App\Model\Company\Company;
use App\Model\Company\PaymentMethod;
use App\Model\Document\Document;
use App\Model\Shared\DomainError;
use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Money;
use App\Model\Shared\Timestamps;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money as BrickMoney;
use Doctrine\ORM\Mapping as ORM;


/** Úhrada dokladu – ručně zadaná nebo z bankovní transakce (bank_transaction_id, párování výpisů). */
#[ORM\Entity]
#[ORM\Table(name: 'payment')]
#[ORM\Index(columns: ['company_id', 'paid_on'])]
class Payment implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;

	#[ORM\ManyToOne(targetEntity: Company::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Company $company;

	#[ORM\ManyToOne(targetEntity: Document::class, inversedBy: 'payments')]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	private Document $document;

	#[ORM\ManyToOne(targetEntity: BankTransaction::class, inversedBy: 'payments')]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?BankTransaction $bankTransaction = null;

	#[ORM\Column(type: 'date_immutable')]
	private \DateTimeImmutable $paidOn;

	/** v měně dokladu */
	#[ORM\Embedded(class: Money::class, columnPrefix: 'amount_')]
	private Money $amount;

	/** v CZK */
	#[ORM\Embedded(class: Money::class, columnPrefix: 'native_amount_')]
	private Money $nativeAmount;

	#[ORM\Column(type: 'decimal', precision: 12, scale: 6)]
	private string $exchangeRate;

	#[ORM\ManyToOne(targetEntity: BankAccount::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?BankAccount $bankAccount;

	#[ORM\ManyToOne(targetEntity: PaymentMethod::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?PaymentMethod $paymentMethod;

	#[ORM\Column(type: 'text')]
	private string $note;

	#[ORM\ManyToOne(targetEntity: User::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	private ?User $createdBy;


	/** Platbu zakládá Document::recordPayment() – ověří stav dokladu a přepočítá úhradu. */
	public function __construct(
		Document $document,
		\DateTimeImmutable $paidOn,
		BrickMoney $amount,
		BrickMoney $nativeAmount,
		?BankAccount $bankAccount,
		?PaymentMethod $paymentMethod,
		string $note,
		?User $createdBy,
		?BankTransaction $bankTransaction = null,
	) {
		// opravný daňový doklad: platba = vrácení odběrateli, záporná
		$refund = $document->getType() === \App\Model\Document\DocumentType::Correction;
		if ($refund ? !$amount->isNegative() : !$amount->isPositive()) {
			throw new DomainError('payment.amount_positive');
		}
		if ($amount->getCurrency()->getCurrencyCode() !== $document->getCurrency()) {
			throw new DomainError('payment.currency_mismatch', ['currency' => $document->getCurrency()]);
		}
		$this->company = $document->getCompany();
		$this->document = $document;
		$this->paidOn = $paidOn;
		$this->amount = Money::of($amount);
		if ($nativeAmount->getCurrency()->getCurrencyCode() !== 'CZK' || ($refund ? !$nativeAmount->isNegative() : !$nativeAmount->isPositive())) {
			throw new DomainError('payment.native_amount_invalid');
		}
		// částka v CZK = skutečně připsaná / stržená z účtu (u CZK dokladu stejná), kurz je z ní odvozený
		$this->nativeAmount = Money::of($nativeAmount);
		$this->exchangeRate = (string) $nativeAmount->getAmount()->dividedBy($amount->getAmount(), 6, RoundingMode::HalfUp);
		$this->bankAccount = $bankAccount;
		$this->paymentMethod = $paymentMethod;
		$this->note = $note;
		$this->createdBy = $createdBy;
		if ($bankTransaction !== null) {
			// pohyb v měně dokladu se kontroluje částkou dokladu, pohyb v CZK částkou v CZK
			$bankTransaction->assertAssignable(
				$bankTransaction->getAmount()->getCurrency()->getCurrencyCode() === $amount->getCurrency()->getCurrencyCode() ? $amount : $nativeAmount,
				$document->isReceived(),
				$refund,
			);
			$this->bankTransaction = $bankTransaction;
			$bankTransaction->attachPayment($this);
		}
	}


	/** převod platby mezi výzvou k úhradě a fakturou z ní (Document::settleWith / reopenFrom); kolekce řeší doklad */
	public function moveTo(Document $document): void
	{
		if ($document->getCompany() !== $this->company || $document->getCurrency() !== $this->amount->toMoney()->getCurrency()->getCurrencyCode()) {
			throw new \LogicException('Platbu jde převést jen na doklad stejné firmy a měny.');
		}
		$this->document = $document;
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getCompany(): Company
	{
		return $this->company;
	}


	public function getDocument(): Document
	{
		return $this->document;
	}


	public function getBankTransaction(): ?BankTransaction
	{
		return $this->bankTransaction;
	}


	public function getPaidOn(): \DateTimeImmutable
	{
		return $this->paidOn;
	}


	public function getAmount(): BrickMoney
	{
		return $this->amount->toMoney();
	}


	/** částka v měně pohybu: v měně dokladu, jinak v CZK (doklad v cizí měně hrazený z CZK účtu) */
	public function amountIn(string $currency): BrickMoney
	{
		return $this->amount->getCurrency() === $currency ? $this->amount->toMoney() : $this->nativeAmount->toMoney();
	}


	public function getNativeAmount(): BrickMoney
	{
		return $this->nativeAmount->toMoney();
	}


	public function getExchangeRate(): BigDecimal
	{
		return BigDecimal::of($this->exchangeRate);
	}


	public function getBankAccount(): ?BankAccount
	{
		return $this->bankAccount;
	}


	public function getPaymentMethod(): ?PaymentMethod
	{
		return $this->paymentMethod;
	}


	public function getNote(): string
	{
		return $this->note;
	}


	public function getCreatedBy(): ?User
	{
		return $this->createdBy;
	}
}
