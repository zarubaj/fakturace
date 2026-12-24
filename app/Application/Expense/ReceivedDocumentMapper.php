<?php

declare(strict_types=1);

namespace App\Application\Expense;

use App\Application\Company\CompanyMapper;
use App\Application\Currency\ExchangeRates;
use App\Application\Schema\InputValidator;
use App\Application\Shared\FieldError;
use App\Application\Shared\Formats;
use App\Application\Shared\TenantContext;
use App\Application\Shared\ValidationFailed;
use App\Model\Company\Company;
use App\Model\Company\CompanyRepository;
use App\Model\Contact\ContactRepository;
use App\Model\Document\DocumentDirection;
use App\Model\Document\DocumentType;
use App\Model\Document\ItemData;
use App\Model\Document\ReceivedData;
use App\Model\Finance\FinanceCategory;
use App\Model\Finance\FinanceCategoryRepository;
use App\Model\NumberSeries\NumberSeriesRepository;
use App\Model\Shared\BankSnapshot;
use App\Model\Legislation\VatRates;
use App\Model\Shared\Clock;
use App\Model\Shared\NotFound;
use App\Model\Shared\PartySnapshot;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Sunfox\Spayd\Model\CzechAccount;
use Sunfox\Spayd\Utilities\IbanUtilities;


/**
 * ReceivedDocumentInput → ReceivedData: validace, odkazy v rámci tenantu (cizí id = chyba pole), výchozí hodnoty
 * (dnešní datum přijetí, DUZP = vystavení, výchozí způsob úhrady, řada PF, výchozí kategorie výdajů, účet dodavatele
 * z kontaktu, kurz ČNB k DUZP).
 */
final class ReceivedDocumentMapper
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly ContactRepository $contacts,
		private readonly NumberSeriesRepository $series,
		private readonly FinanceCategoryRepository $categories,
		private readonly ExchangeRates $rates,
		private readonly Clock $clock,
		private readonly VatRates $vatRates,
	) {
	}


	/**
	 * @param array<mixed> $input
	 * @return array{DocumentType, ReceivedData}
	 */
	public function map(TenantContext $ctx, Company $company, array $input): array
	{
		$v = InputValidator::validate(ReceivedInputs::document(), $input);
		$errors = [];
		$type = DocumentType::from(CompanyMapper::str($v['type'] ?? 'invoice'));

		$contact = null;
		if (isset($v['contactId'])) {
			try {
				$contact = $this->contacts->get($ctx->accountId, (int) $v['contactId']);
			} catch (NotFound) {
				$errors[] = new FieldError('contactId', 'not_found');
			}
		}
		/** @var array<string, mixed> $s */
		$s = is_array($v['supplier'] ?? null) ? $v['supplier'] : [];
		$supplier = new PartySnapshot(
			CompanyMapper::strOrNull($s['name'] ?? null) ?? '',
			CompanyMapper::strOrNull($s['ico'] ?? null),
			CompanyMapper::strOrNull($s['dic'] ?? null),
			CompanyMapper::strOrNull($s['street'] ?? null) ?? '',
			CompanyMapper::strOrNull($s['city'] ?? null) ?? '',
			CompanyMapper::strOrNull($s['zip'] ?? null) ?? '',
			CompanyMapper::strOrNull($s['country'] ?? null) ?? 'CZ',
			CompanyMapper::strOrNull($s['email'] ?? null),
		);

		$today = $this->clock->today();
		$issueDate = isset($v['issueDate']) ? Formats::parseDate(CompanyMapper::str($v['issueDate']), 'issueDate') : $today;
		$taxableSupplyDate = isset($v['taxableSupplyDate']) ? Formats::parseDate(CompanyMapper::str($v['taxableSupplyDate']), 'taxableSupplyDate') : $issueDate;
		$receivedAt = isset($v['receivedAt']) ? Formats::parseDate(CompanyMapper::str($v['receivedAt']), 'receivedAt') : max($today, $issueDate);
		$dueDate = $type === DocumentType::Receipt || !isset($v['dueDate'])
			? $issueDate
			: Formats::parseDate(CompanyMapper::str($v['dueDate']), 'dueDate');

		$method = null;
		if (isset($v['paymentMethodId'])) {
			try {
				$method = $this->companies->getPaymentMethod($company->getId(), (int) $v['paymentMethodId']);
			} catch (NotFound) {
				$errors[] = new FieldError('paymentMethodId', 'not_found');
			}
		} else {
			$methods = $this->companies->listPaymentMethods($company->getId(), onlyActive: true);
			$method = array_values(array_filter($methods, static fn($m) => $m->isDefault()))[0] ?? $methods[0] ?? null;
		}

		$supplierBank = $this->supplierBank(is_array($v['supplierBankAccount'] ?? null) ? $v['supplierBankAccount'] : [], $errors)
			?? ($contact?->getDefaultBankAccount() !== null
				? new BankSnapshot($contact->getDefaultBankAccount()->getAccountNumber(), $contact->getDefaultBankAccount()->getBankCode(),
					$contact->getDefaultBankAccount()->getIban(), $contact->getDefaultBankAccount()->getBic())
				: new BankSnapshot);

		$category = isset($v['categoryId']) ? $this->category($company, $v['categoryId'], 'categoryId', $errors) : $company->getDefaultExpenseCategory();

		$currency = CompanyMapper::str($v['currency'] ?? 'CZK');
		$exchangeRate = null;
		if ($currency !== 'CZK') {
			$exchangeRate = isset($v['exchangeRate']) ? BigDecimal::of(CompanyMapper::str($v['exchangeRate'])) : $this->rates->rate($currency, $taxableSupplyDate);
		}

		$items = [];
		foreach (array_values(is_array($v['items'] ?? null) ? $v['items'] : []) as $i => $item) {
			/** @var array<string, mixed> $item */
			$quantity = BigDecimal::of(CompanyMapper::str($item['quantity'] ?? '1'));
			if (!$quantity->isPositive()) {
				$errors[] = new FieldError("items.$i.quantity", 'positive');
				continue;
			}
			$rate = CompanyMapper::str($item['vatRate'] ?? '21');
			if ($rate !== 'none' && !$this->vatRates->isValidAt($rate, $taxableSupplyDate)) {
				$errors[] = new FieldError("items.$i.vatRate", 'vat.rate_invalid_at_date', [
					'rate' => $rate,
					'date' => $taxableSupplyDate->format('j. n. Y'),
					'rates' => implode(', ', array_map(static fn($r) => $r->rate . ' %', $this->vatRates->at($taxableSupplyDate))),
				]);
				continue;
			}
			$items[] = new ItemData(
				CompanyMapper::str($item['name']),
				$quantity,
				CompanyMapper::strOrNull($item['unit'] ?? null) ?? '-',
				Money::of(CompanyMapper::str($item['unitPrice']), $currency),
				isset($item['categoryId']) ? $this->category($company, $item['categoryId'], "items.$i.categoryId", $errors) : null,
				$rate === 'none' ? null : BigDecimal::of($rate),
			);
		}

		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}
		return [$type, new ReceivedData(
			contact: $contact,
			supplier: $supplier,
			supplierNumber: CompanyMapper::strOrNull($v['supplierNumber'] ?? null),
			issueDate: $issueDate,
			taxableSupplyDate: $taxableSupplyDate,
			receivedAt: $receivedAt,
			dueDate: $dueDate,
			paymentMethod: $method,
			supplierBank: $supplierBank,
			numberSeries: $this->series->findDefault($company->getId(), $type, DocumentDirection::Received),
			variableSymbol: CompanyMapper::strOrNull($v['variableSymbol'] ?? null),
			constantSymbol: CompanyMapper::strOrNull($v['constantSymbol'] ?? null),
			specificSymbol: CompanyMapper::strOrNull($v['specificSymbol'] ?? null),
			items: $items,
			pricesIncludeVat: (bool) ($v['pricesIncludeVat'] ?? false),
			category: $category,
			taxDeductible: isset($v['taxDeductible']) ? (bool) $v['taxDeductible'] : null,
			vatDeductible: (bool) ($v['vatDeductible'] ?? true),
			vatDeductionRatio: (int) ($v['vatDeductionRatio'] ?? 100),
			reverseCharge: (bool) ($v['reverseCharge'] ?? false),
			declaredTotal: isset($v['declaredTotal']) ? Money::of(CompanyMapper::str($v['declaredTotal']), $currency) : null,
			currency: $currency,
			exchangeRate: $exchangeRate,
			note: CompanyMapper::strOrNull($v['note'] ?? null) ?? '',
		)];
	}


	/**
	 * @param array<string, mixed> $b
	 * @param list<FieldError> $errors
	 */
	private function supplierBank(array $b, array &$errors): ?BankSnapshot
	{
		$number = CompanyMapper::strOrNull($b['accountNumber'] ?? null);
		$code = CompanyMapper::strOrNull($b['bankCode'] ?? null);
		$iban = CompanyMapper::strOrNull($b['iban'] ?? null);
		if ($number === null && $code === null && $iban === null) {
			return null;
		}
		if (($number === null) !== ($code === null)) {
			$errors[] = new FieldError('supplierBankAccount.accountNumber', 'contact.bank_account_incomplete');
			return null;
		}
		$iban ??= $number !== null && $code !== null ? IbanUtilities::computeIbanFromBankAccount(new CzechAccount($number . '/' . $code)) : null;
		return new BankSnapshot($number, $code, $iban, CompanyMapper::strOrNull($b['bic'] ?? null));
	}


	/** @param list<FieldError> $errors */
	private function category(Company $company, mixed $id, string $field, array &$errors): ?FinanceCategory
	{
		try {
			return $this->categories->get($company->getId(), (int) (is_scalar($id) ? $id : 0));
		} catch (NotFound) {
			$errors[] = new FieldError($field, 'not_found');
			return null;
		}
	}
}
