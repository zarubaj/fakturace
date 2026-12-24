<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Currency\ExchangeRates;
use App\Model\Account\User;
use App\Model\Company\PaymentMethodCode;
use App\Model\Contact\ContactRepository;
use App\Model\Document\Document;
use App\Model\Document\DocumentDirection;
use App\Model\Document\DocumentRepository;
use App\Model\Document\DocumentType;
use App\Model\Payment\BankTransaction;
use App\Model\Payment\MatchStatus;
use App\Model\Payment\Payment;
use App\Model\Shared\DomainError;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;


/**
 * Párování bankovních pohybů s doklady: příchozí platba ↔ vydaná faktura, odchozí ↔ přijatý doklad. Automaticky jen
 * jednoznačná shoda (jinak kandidáti k ručnímu přiřazení):
 *
 * 1. VS pohybu = VS dokladu (bez úvodních nul), stejná měna a nepřiřazená částka = nedoplatek přesně;
 * 2. doklad v cizí měně a pohyb v CZK: shodný VS a částka v toleranci ±5 % od odhadu kurzem ČNB;
 * 3. odchozí platba kartou bez VS (zapnuto ve firmě): přijatý doklad se způsobem úhrady kartou, přesná částka,
 *    datum vystavení ±1 den od zaúčtování;
 * 4. odchozí platba s VS opravného daňového dokladu a částkou = dosud nevrácená část (vrácení peněz
 *    odběrateli) – platba ODD je záporná.
 *
 * Více shod = nic se nespáruje. Po spárování se protiúčet uloží ke kontaktu dokladu.
 */
final class PaymentMatcher
{
	private const int CandidateLimit = 50;

	/** tolerance odhadu částky v cizí měně (podíl) */
	private const string ForeignTolerance = '0.05';

	/** okno pro platbu kartou ve dnech */
	private const int CardDays = 1;


	public function __construct(
		private readonly DocumentRepository $documents,
		private readonly ContactRepository $contacts,
		private readonly ExchangeRates $rates,
	) {
	}


	/** jednoznačná shoda → platba s vazbou na transakci; jinak null */
	public function autoMatch(BankTransaction $transaction, ?User $user): ?Payment
	{
		if ($transaction->getMatchStatus() !== MatchStatus::Unmatched) {
			return null;
		}
		$amount = $transaction->unassignedAmount();
		$direction = self::documentDirection($transaction);
		$companyId = $this->companyId($transaction);
		$currency = $amount->getCurrency()->getCurrencyCode();
		$vs = $transaction->getVariableSymbol();

		if ($vs !== null) {
			$exact = array_values(array_filter(
				$this->documents->listOpen($companyId, $currency, $vs, direction: $direction),
				static fn(Document $d): bool => $d->remainingAmount()->isEqualTo($amount),
			));
			if ($direction === DocumentDirection::Received) {
				$exact = [...$exact, ...$this->openRefunds($companyId, $currency, $vs, $amount)];
			}
			if (count($exact) === 1) {
				return $this->assign($transaction, $exact[0], $amount, $user);
			}
			if ($exact === [] && $currency === 'CZK') {
				$foreign = array_values(array_filter(
					$this->documents->listOpenByVariableSymbol($companyId, $vs, $direction),
					fn(Document $d): bool => $d->isForeignCurrency() && $this->withinForeignTolerance($d, $amount, $transaction->getBookedOn()),
				));
				if (count($foreign) === 1) {
					return $this->assign($transaction, $foreign[0], $amount, $user);
				}
			}
			return null;
		}

		if ($direction === DocumentDirection::Received && $transaction->getBankAccount()->getCompany()->isBankCardAutoMatch()) {
			$card = $this->cardCandidates($transaction);
			if (count($card) === 1) {
				return $this->assign($transaction, $card[0], $amount, $user);
			}
		}
		return null;
	}


	/**
	 * Platba dokladu z pohybu. $amount je v měně pohybu (kladně). Doklad v cizí měně z CZK pohybu: CZK částka = $amount,
	 * částka v měně dokladu = $documentAmount, výchozí celý nedoplatek. Pohyb v měně dokladu
	 * (cizí): CZK částka podle kurzu ČNB ke dni zaúčtování.
	 */
	public function assign(BankTransaction $transaction, Document $document, Money $amount, ?User $user, ?Money $documentAmount = null): Payment
	{
		if ($document->getType() === DocumentType::Correction) {
			return $this->assignRefund($transaction, $document, $amount, $user, $documentAmount);
		}
		$txCurrency = $amount->getCurrency()->getCurrencyCode();
		$native = null;
		if ($txCurrency === $document->getCurrency()) {
			$documentAmount = $amount;
			if ($document->isForeignCurrency()) {
				$native = Money::of($amount->getAmount()->multipliedBy($this->rates->rate($txCurrency, $transaction->getBookedOn()))->toScale(2, RoundingMode::HalfUp), 'CZK');
			}
		} elseif ($txCurrency === 'CZK') {
			$documentAmount ??= $document->remainingAmount();
			if (!$documentAmount->isPositive()) {
				throw new DomainError('bank.assign.document_settled');
			}
			$native = $amount;
		} else {
			throw new DomainError('payment.currency_mismatch', ['currency' => $document->getCurrency()]);
		}
		$payment = $document->recordPayment(
			$transaction->getBookedOn(),
			$documentAmount,
			$transaction->getBankAccount(),
			$document->getPaymentMethod(),
			'',
			$user,
			$transaction,
			$native,
		);
		// protiúčet ke kontaktu dokladu (učení pro další párování a úhrady)
		$document->getContact()?->learnBankAccount($transaction->getCounterpartyAccount(), $transaction->getCounterpartyBankCode());
		return $payment;
	}


	/**
	 * Vrácení peněz k opravnému dokladu z odchozího pohybu: platba = −$amount (v měně dokladu), u cizí měny z CZK
	 * pohybu −$documentAmount (výchozí celá nevrácená část) a CZK částka −$amount.
	 */
	private function assignRefund(BankTransaction $transaction, Document $document, Money $amount, ?User $user, ?Money $documentAmount): Payment
	{
		$txCurrency = $amount->getCurrency()->getCurrencyCode();
		$native = null;
		if ($txCurrency === $document->getCurrency()) {
			$documentAmount = $amount;
			if ($document->isForeignCurrency()) {
				$native = Money::of($amount->getAmount()->multipliedBy($this->rates->rate($txCurrency, $transaction->getBookedOn()))->toScale(2, RoundingMode::HalfUp), 'CZK');
			}
		} elseif ($txCurrency === 'CZK') {
			$documentAmount = $documentAmount?->abs() ?? $document->remainingAmount(); // nevrácená část
			if ($documentAmount->isZero()) {
				throw new DomainError('bank.assign.document_settled');
			}
			$native = $amount;
		} else {
			throw new DomainError('payment.currency_mismatch', ['currency' => $document->getCurrency()]);
		}
		return $document->recordPayment(
			$transaction->getBookedOn(),
			$documentAmount->negated(),
			$transaction->getBankAccount(),
			$document->getPaymentMethod(),
			'',
			$user,
			$transaction,
			$native?->negated(),
		);
	}


	/**
	 * otevřené opravné doklady (dosud nevrácené) se shodným VS a nevrácenou částkou = $amount
	 * @return list<Document>
	 */
	private function openRefunds(int $companyId, string $currency, ?string $vs, ?Money $amount): array
	{
		return array_values(array_filter(
			$this->documents->listOpen($companyId, $currency, $vs, type: DocumentType::Correction),
			static fn(Document $d): bool => $amount === null || $d->remainingAmount()->isEqualTo($amount),
		));
	}


	/** @return list<MatchCandidateDto> */
	public function candidates(BankTransaction $transaction): array
	{
		$amount = $transaction->unassignedAmount();
		if (in_array($transaction->getMatchStatus(), [MatchStatus::Ignored, MatchStatus::Categorized], true) || $amount->isZero()) {
			return [];
		}
		$direction = self::documentDirection($transaction);
		$companyId = $this->companyId($transaction);
		$vs = $transaction->getVariableSymbol() === null ? null : ltrim($transaction->getVariableSymbol(), '0');
		$currency = $amount->getCurrency()->getCurrencyCode();
		// doklady se shodným VS vždy (i v cizí měně a mimo limit seznamu otevřených), pak ostatní otevřené
		$documents = [];
		$open = [
			...($vs !== null ? $this->documents->listOpenByVariableSymbol($companyId, $vs, $direction) : []),
			...$this->documents->listOpen($companyId, $currency, direction: $direction),
			// odchozí pohyb může být vrácení peněz k opravnému dokladu
			...($direction === DocumentDirection::Received ? $this->openRefunds($companyId, $currency, null, null) : []),
		];
		foreach ($open as $document) {
			$documents[$document->getId()] ??= $document;
		}
		// kontakty s protiúčtem pohybu
		$contactIds = array_map(
			static fn($c) => $c->getId(),
			$this->contacts->findByBankAccount($transaction->getBankAccount()->getCompany()->getAccountId(), $transaction->getCounterpartyAccount(), $transaction->getCounterpartyBankCode()),
		);
		$ranked = [];
		foreach (array_values($documents) as $index => $document) {
			$vsMatch = $vs !== null && $vs !== '' && ltrim((string) $document->getVariableSymbol(), '0') === $vs;
			$amountMatch = $document->getCurrency() === $currency
				? $document->remainingAmount()->isEqualTo($amount)
				: $currency === 'CZK' && $this->withinForeignTolerance($document, $amount, $transaction->getBookedOn());
			$accountMatch = $document->getContact() !== null && in_array($document->getContact()->getId(), $contactIds, true);
			$score = ($vsMatch ? 0 : 4) + ($amountMatch ? 0 : 2) + ($accountMatch ? 0 : 1);
			$ranked[] = [$score, $index, MatchCandidateDto::from($document, $vsMatch, $amountMatch, $accountMatch)];
		}
		usort($ranked, static fn(array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
		return array_map(static fn(array $r): MatchCandidateDto => $r[2], array_slice($ranked, 0, self::CandidateLimit));
	}


	/**
	 * odchozí platba kartou bez VS: přijaté doklady placené kartou s přesnou částkou a datem ±1 den
	 * @return list<Document>
	 */
	private function cardCandidates(BankTransaction $transaction): array
	{
		$amount = $transaction->unassignedAmount();
		$booked = $transaction->getBookedOn();
		$from = $booked->modify('-' . self::CardDays . ' day');
		$to = $booked->modify('+' . self::CardDays . ' day');
		return array_values(array_filter(
			$this->documents->listOpen($this->companyId($transaction), $amount->getCurrency()->getCurrencyCode(), direction: DocumentDirection::Received),
			static fn(Document $d): bool => $d->getPaymentMethod()?->getCode() === PaymentMethodCode::Card
				&& $d->remainingAmount()->isEqualTo($amount)
				&& $d->getIssueDate() >= $from && $d->getIssueDate() <= $to,
		));
	}


	/** CZK částka pohybu v toleranci ±5 % od nedoplatku dokladu přepočteného kurzem ČNB ke dni zaúčtování */
	private function withinForeignTolerance(Document $document, Money $czk, \DateTimeImmutable $date): bool
	{
		try {
			$rate = $this->rates->rate($document->getCurrency(), $date);
		} catch (DomainError) {
			return false;
		}
		$estimate = $document->remainingAmount()->getAmount()->multipliedBy($rate);
		if (!$estimate->isPositive()) {
			return false;
		}
		$difference = $czk->getAmount()->minus($estimate)->abs();
		return $difference->isLessThanOrEqualTo($estimate->multipliedBy(BigDecimal::of(self::ForeignTolerance)));
	}


	private static function documentDirection(BankTransaction $transaction): DocumentDirection
	{
		return $transaction->isIncoming() ? DocumentDirection::Issued : DocumentDirection::Received;
	}


	private function companyId(BankTransaction $transaction): int
	{
		return $transaction->getBankAccount()->getCompany()->getId();
	}
}
