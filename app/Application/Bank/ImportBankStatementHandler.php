<?php

declare(strict_types=1);

namespace App\Application\Bank;

use App\Application\Mail\ProformaInvoiceMailService;
use App\Application\Invoice\IssueInvoiceFromProformaHandler;
use App\Application\Company\CompanyMapper;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Account\AccountRepository;
use App\Model\Bank\ParsedStatement;
use App\Model\Bank\StatementParseError;
use App\Model\Company\BankAccount;
use App\Model\Company\Company;
use App\Model\Company\CompanyRepository;
use App\Model\Payment\BankStatementImport;
use App\Model\Payment\BankTransaction;
use App\Model\Payment\BankTransactionRepository;
use App\Model\Payment\TransactionSource;
use App\Model\Shared\DomainError;
use App\Model\Shared\Money;
use App\Model\Shared\NotFound;
use Brick\Money\Money as BrickMoney;


/**
 * Import souboru bankovního výpisu: rozpoznání formátu, kontrola účtu a měny, uložení nových transakcí
 * (deduplikace podle external_id v rámci účtu) a u účtů se zapnutým párováním automatické spárování s fakturami.
 */
final class ImportBankStatementHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly AccountRepository $accounts,
		private readonly BankTransactionRepository $transactions,
		private readonly BankStatementReader $reader,
		private readonly PaymentMatcher $matcher,
		private readonly PaymentRuleService $rules,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly IssueInvoiceFromProformaHandler $proformas,
		private readonly ProformaInvoiceMailService $mailer,
	) {
	}


	/** @param array<mixed> $input BankInputs::import() */
	public function handle(TenantContext $ctx, array $input): ImportResultDto
	{
		$ctx->requireScope('bank:write');
		$v = InputValidator::validate(BankInputs::import($this->reader->formats()), $input);
		$content = base64_decode(CompanyMapper::str($v['content']), true);
		if ($content === false) {
			throw ValidationFailed::field('content', 'base64');
		}
		if (trim($content) === '') {
			throw ValidationFailed::field('content', 'bank.import.empty');
		}
		if (strlen($content) > BankInputs::MaxFileBytes) {
			throw ValidationFailed::field('content', 'bank.import.too_large', ['max' => '5 MB']);
		}
		$filename = CompanyMapper::str($v['filename'] ?? 'vypis');
		try {
			$read = $this->reader->read($content, $filename, CompanyMapper::strOrNull($v['format'] ?? null));
		} catch (StatementParseError $e) {
			throw ValidationFailed::field('content', $e->errorCode, $e->params);
		} catch (DomainError $e) {
			throw ValidationFailed::field(isset($v['format']) ? 'format' : 'content', $e->errorCode, $e->params);
		}
		$sha256 = hash('sha256', $content);
		$bankAccountId = isset($v['bankAccountId']) ? (int) $v['bankAccountId'] : null;

		$result = $this->transaction->run(function () use ($ctx, $read, $filename, $sha256, $bankAccountId): ImportResultDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$user = $ctx->userId === null ? null : $this->accounts->getUser($ctx->userId);
			$imports = [];
			$new = [];
			$seen = []; // external_id z dřívějších výpisů téhož souboru (ještě neuložené)
			foreach ($read['statements'] as $statement) {
				$account = $this->resolveAccount($company, $statement, $bankAccountId);
				$import = new BankStatementImport(
					$account, $read['format'], $filename, $sha256, $statement->statementNumber, $statement->periodFrom, $statement->periodTo,
					$statement->openingBalance === null ? null : (string) $statement->openingBalance->toScale(2),
					$statement->closingBalance === null ? null : (string) $statement->closingBalance->toScale(2),
					$user,
				);
				$this->transactions->add($import);
				$existing = ($seen[$account->getId()] ?? []) + array_flip($this->transactions->existingExternalIds(
					$account->getId(), array_values(array_unique(array_map(static fn($t) => $t->externalId, $statement->transactions))),
				));
				$imported = [];
				foreach ($statement->transactions as $parsed) {
					if (isset($existing[$parsed->externalId])) {
						continue;
					}
					$existing[$parsed->externalId] = true;
					if ($parsed->currency !== null && $parsed->currency !== $account->getCurrency()) {
						throw ValidationFailed::field('content', 'bank.import.currency_mismatch', ['currency' => $parsed->currency, 'account' => $account->getCurrency()]);
					}
					$transaction = new BankTransaction(
						$account, $parsed->bookedOn, Money::of(BrickMoney::of($parsed->amount, $account->getCurrency())), $parsed->externalId, TransactionSource::Import,
					);
					$transaction->describe(
						$parsed->counterparty?->account(), $parsed->counterparty?->bankCode, $parsed->counterpartyName,
						$parsed->variableSymbol, $parsed->constantSymbol, $parsed->specificSymbol, $parsed->message,
						['format' => $read['format']] + $parsed->raw, $import,
					);
					$this->transactions->add($transaction);
					$imported[] = $transaction;
				}
				$seen[$account->getId()] = $existing;
				$import->count(count($statement->transactions), count($imported), count($statement->transactions) - count($imported));
				$imports[] = $import;
				$new[] = [$import, $imported];
			}
			$this->transaction->flush();

			$matchedTotal = 0;
			foreach ($new as [$import, $imported]) {
				$matched = 0;
				if ($import->getBankAccount()->isPairingEnabled()) {
					foreach ($imported as $transaction) {
						$payment = $this->matcher->autoMatch($transaction, $user);
						if ($payment !== null) {
							$matched++;
							$this->transaction->flush();
							$this->audit->record($ctx, 'payment.matched', 'document', $payment->getDocument()->getId(), [
								'paymentId' => $payment->getId(),
								'bankTransactionId' => $transaction->getId(),
								'amount' => (string) $payment->getAmount()->getAmount(),
								'paymentStatus' => $payment->getDocument()->getPaymentStatus()->value,
							]);
							// uhrazená výzva k úhradě → faktura (platba pak patří faktuře)
							$this->proformas->afterPayment($ctx, $payment->getDocument());
						}
					}
				}
				$import->setMatchedCount($matched);
				$matchedTotal += $matched;
			}
			// pravidla plateb na pohyby, které nespároval žádný doklad (nezávisle na automatickém párování)
			$ruleResult = $this->rules->apply(array_merge(...array_column($new, 1)));
			$this->transaction->flush();
			foreach ($imports as $import) {
				$this->audit->record($ctx, 'bank_statement.imported', 'bank_statement_import', $import->getId(), [
					'format' => $import->getFormat(),
					'bankAccountId' => $import->getBankAccount()->getId(),
					'imported' => $import->getImportedCount(),
					'duplicates' => $import->getDuplicateCount(),
					'matched' => $import->getMatchedCount(),
				]);
			}
			return new ImportResultDto(
				$read['format'],
				array_map(BankStatementImportDto::from(...), $imports),
				array_sum(array_map(static fn($i) => $i->getImportedCount(), $imports)),
				array_sum(array_map(static fn($i) => $i->getDuplicateCount(), $imports)),
				$matchedTotal,
				$ruleResult->matchedCount,
				$ruleResult->skippedCount,
				$ruleResult->skippedRules,
			);
		});
		$this->mailer->dispatch($ctx); // faktury z uhrazených výzev – e-mail až po commitu
		return $result;
	}


	/** zvolený účet musí odpovídat číslu účtu ve výpisu; bez volby se účet najde podle čísla */
	private function resolveAccount(Company $company, ParsedStatement $statement, ?int $bankAccountId): BankAccount
	{
		$number = $statement->account;
		if ($bankAccountId !== null) {
			try {
				$account = $this->companies->getBankAccount($company->getId(), $bankAccountId);
			} catch (NotFound) {
				throw ValidationFailed::field('bankAccountId', 'not_found');
			}
			if ($number !== null && !$account->hasNumber($number->prefix, $number->number, $number->bankCode)) {
				throw ValidationFailed::field('bankAccountId', 'bank.import.account_mismatch', ['account' => (string) $number]);
			}
			return $account;
		}
		if ($number === null) {
			throw ValidationFailed::field('bankAccountId', 'bank.import.account_required');
		}
		foreach ($this->companies->listBankAccounts($company->getId()) as $account) {
			if ($account->hasNumber($number->prefix, $number->number, $number->bankCode)) {
				return $account;
			}
		}
		throw ValidationFailed::field('bankAccountId', 'bank.import.account_not_found', ['account' => (string) $number]);
	}
}
