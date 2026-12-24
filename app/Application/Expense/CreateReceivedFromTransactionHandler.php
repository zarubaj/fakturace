<?php

declare(strict_types=1);

namespace App\Application\Expense;

use App\Application\Bank\PaymentMatcher;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Account\AccountRepository;
use App\Model\Company\CompanyRepository;
use App\Model\Company\PaymentMethodCode;
use App\Model\Contact\ContactRepository;
use App\Model\Document\DocumentDirection;
use App\Model\Document\DocumentRepository;
use App\Model\Payment\BankTransaction;
use App\Model\Payment\BankTransactionRepository;
use App\Model\Payment\MatchStatus;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/**
 * Přijatý doklad z nespárovaného odchozího pohybu (Fakturoid „náklad z platby“): předvyplní dodavatele podle
 * protiúčtu (kontakt s tímto účtem, jinak název z výpisu), datum, VS a částku; doklad se zaeviduje a pohyb se s ním
 * rovnou spáruje. Vstup = obsah přijatého dokladu (ReceivedInputs::document), vynechaná pole doplní pohyb.
 */
final class CreateReceivedFromTransactionHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly AccountRepository $accounts,
		private readonly BankTransactionRepository $transactions,
		private readonly ContactRepository $contacts,
		private readonly DocumentRepository $documents,
		private readonly SaveReceivedDocumentHandler $save,
		private readonly PaymentMatcher $matcher,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	/**
	 * předvyplnění dokladu z pohybu (UI editor i výchozí hodnoty služby)
	 * @return array<string, mixed> ReceivedInputs::document()
	 */
	public function defaults(TenantContext $ctx, int $transactionId): array
	{
		$ctx->requireScope('expenses:write');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$tx = $this->transactions->get($company->getId(), $transactionId);
		self::assertUsable($tx);
		$contact = $this->contacts->findByBankAccount($company->getAccountId(), $tx->getCounterpartyAccount(), $tx->getCounterpartyBankCode())[0] ?? null;
		$card = $tx->getCounterpartyAccount() === null;
		$method = null;
		foreach ($this->companies->listPaymentMethods($company->getId(), onlyActive: true) as $m) {
			if ($m->getCode() === ($card ? PaymentMethodCode::Card : PaymentMethodCode::Transfer)) {
				$method = $m->getId();
				break;
			}
		}
		$date = $tx->getBookedOn()->format('Y-m-d');
		$name = trim((string) ($tx->getMessage() ?? $tx->getCounterpartyName() ?? ''));
		return array_filter([
			'type' => $card ? 'receipt' : 'invoice',
			'contactId' => $contact?->getId(),
			'supplier' => $contact === null ? ['name' => $tx->getCounterpartyName() ?? $tx->getCounterpartyAccount()] : null,
			'issueDate' => $date,
			'taxableSupplyDate' => $date,
			'receivedAt' => $date,
			'dueDate' => $date,
			'paymentMethodId' => $method,
			'supplierBankAccount' => $contact === null && !$card ? ['accountNumber' => $tx->getCounterpartyAccount(), 'bankCode' => $tx->getCounterpartyBankCode()] : null,
			'variableSymbol' => $tx->getVariableSymbol() !== null && preg_match('~^\d{1,10}$~D', $tx->getVariableSymbol()) ? $tx->getVariableSymbol() : null,
			'currency' => $tx->getAmount()->getCurrency()->getCurrencyCode(),
			'items' => [[
				'name' => mb_substr($name !== '' ? $name : 'Platba', 0, 255),
				'quantity' => '1',
				'unitPrice' => (string) $tx->unassignedAmount()->getAmount(),
				'vatRate' => 'none',
			]],
		], static fn($v) => $v !== null);
	}


	/** @param array<mixed> $input ReceivedInputs::document(); vynechaná pole z pohybu */
	public function handle(TenantContext $ctx, int $transactionId, array $input = []): ReceivedDocumentDto
	{
		$ctx->requireScope('expenses:write');
		$ctx->requireScope('bank:write');
		$data = $input + $this->defaults($ctx, $transactionId);
		return $this->transaction->run(function () use ($ctx, $transactionId, $data): ReceivedDocumentDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$tx = $this->transactions->get($company->getId(), $transactionId);
			self::assertUsable($tx);
			$created = $this->save->handle($ctx, null, $data, record: true);
			$document = $this->documents->get($company->getId(), $created->id, DocumentDirection::Received);
			$rest = $tx->unassignedAmount();
			$amount = $document->getCurrency() === $rest->getCurrency()->getCurrencyCode() && $document->remainingAmount()->isLessThan($rest)
				? $document->remainingAmount()
				: $rest;
			$user = $ctx->userId === null ? null : $this->accounts->getUser($ctx->userId);
			$payment = $this->matcher->assign($tx, $document, $amount, $user);
			$this->transaction->flush();
			$this->audit->record($ctx, 'payment.assigned', 'document', $document->getId(), [
				'paymentId' => $payment->getId(), 'bankTransactionId' => $tx->getId(), 'amount' => (string) $amount->getAmount(), 'createdFromTransaction' => true,
			]);
			return ReceivedDocumentDto::from($document, $this->clock->today());
		});
	}


	private static function assertUsable(BankTransaction $tx): void
	{
		if ($tx->isIncoming()) {
			throw new DomainError('bank.assign.incoming_received');
		}
		if (!in_array($tx->getMatchStatus(), [MatchStatus::Unmatched, MatchStatus::Partial], true) || $tx->unassignedAmount()->isZero()) {
			throw new DomainError('bank.assign.fully_assigned');
		}
	}
}
