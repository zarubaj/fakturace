<?php

declare(strict_types=1);

namespace App\Application\Invoice;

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
use App\Model\Document\DocumentType;
use App\Model\Document\DraftData;
use App\Model\Document\ItemData;
use App\Model\Document\VatMode;
use App\Model\Finance\FinanceCategory;
use App\Model\Finance\FinanceCategoryRepository;
use App\Model\Legislation\VatRates;
use App\Model\NumberSeries\NumberSeriesRepository;
use App\Model\Shared\Clock;
use App\Model\Shared\NotFound;
use App\Model\Shared\PartySnapshot;
use Brick\Math\BigDecimal;
use Brick\Money\Money;


/**
 * InvoiceInput (pole) → DraftData: validace, načtení odkazů v rámci tenantu (cizí id = chyba pole)
 * a výchozí hodnoty (dnešní datum, splatnost kontaktu / firmy, výchozí způsob úhrady, účet a řada).
 */
final class InvoiceDraftMapper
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
	 * @param bool $defaultSeries bez seriesId výchozí řada typu (koncept); u vystaveného dokladu se řada nemění
	 */
	public function map(TenantContext $ctx, Company $company, array $input, DocumentType $type = DocumentType::Invoice, bool $defaultSeries = true): DraftData
	{
		$v = InputValidator::validate(InvoiceInputs::invoice(), $input);
		$errors = [];

		$contact = null;
		if (isset($v['contactId'])) {
			try {
				$contact = $this->contacts->get($ctx->accountId, (int) $v['contactId']);
			} catch (NotFound) {
				$errors[] = new FieldError('contactId', 'not_found');
			}
		}
		/** @var array<string, mixed> $c */
		$c = is_array($v['customer'] ?? null) ? $v['customer'] : [];
		$customer = new PartySnapshot(
			CompanyMapper::strOrNull($c['name'] ?? null) ?? '',
			CompanyMapper::strOrNull($c['ico'] ?? null),
			CompanyMapper::strOrNull($c['dic'] ?? null),
			CompanyMapper::strOrNull($c['street'] ?? null) ?? '',
			CompanyMapper::strOrNull($c['city'] ?? null) ?? '',
			CompanyMapper::strOrNull($c['zip'] ?? null) ?? '',
			CompanyMapper::strOrNull($c['country'] ?? null) ?? 'CZ',
			CompanyMapper::strOrNull($c['email'] ?? null),
		);

		$issueDate = isset($v['issueDate']) ? Formats::parseDate(CompanyMapper::str($v['issueDate']), 'issueDate') : $this->clock->today();
		$dueDays = $contact?->getDefaultDueDays() ?? $company->getDefaultDueDays();
		$dueDate = isset($v['dueDate'])
			? Formats::parseDate(CompanyMapper::str($v['dueDate']), 'dueDate')
			: $issueDate->modify("+$dueDays days");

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

		$currency = CompanyMapper::str($v['currency'] ?? $company->getDefaultCurrency());
		$bankAccount = null;
		if (isset($v['bankAccountId'])) {
			try {
				$bankAccount = $this->companies->getBankAccount($company->getId(), (int) $v['bankAccountId']);
			} catch (NotFound) {
				$errors[] = new FieldError('bankAccountId', 'not_found');
			}
		} elseif ($method === null || $method->requiresBankAccount() || $method->showsBankDetails()) {
			// výchozí účet v měně dokladu (výchozí účet firmy, jinak první v měně), bez účtu v měně výchozí účet firmy
			$accounts = array_values(array_filter($this->companies->listBankAccounts($company->getId(), onlyActive: true), static fn($a) => !$a->isCash()));
			$inCurrency = array_values(array_filter($accounts, static fn($a) => $a->getCurrency() === $currency));
			$bankAccount = array_values(array_filter($inCurrency, static fn($a) => $a->isDefault()))[0] ?? $inCurrency[0]
				?? array_values(array_filter($accounts, static fn($a) => $a->isDefault()))[0] ?? $accounts[0] ?? null;
		}

		$series = null;
		if (isset($v['seriesId'])) {
			try {
				$series = $this->series->get($company->getId(), (int) $v['seriesId']);
			} catch (NotFound) {
				$errors[] = new FieldError('seriesId', 'not_found');
			}
		} elseif ($defaultSeries) {
			$series = $this->series->findDefault($company->getId(), $type);
		}
		if ($series !== null && $series->getDocumentType() !== $type) {
			$errors[] = new FieldError('seriesId', 'series_type_mismatch');
		}

		$periodFrom = isset($v['periodFrom']) ? Formats::parseDate(CompanyMapper::str($v['periodFrom']), 'periodFrom') : null;
		$periodTo = isset($v['periodTo']) ? Formats::parseDate(CompanyMapper::str($v['periodTo']), 'periodTo') : null;
		if (($periodFrom === null) !== ($periodTo === null)) {
			$errors[] = new FieldError($periodFrom === null ? 'periodFrom' : 'periodTo', 'required');
		} elseif ($periodFrom !== null && $periodTo !== null && $periodTo < $periodFrom) {
			$errors[] = new FieldError('periodTo', 'period_reversed');
		}

		$category = isset($v['categoryId']) ? $this->category($company, $v['categoryId'], 'categoryId', $errors) : $company->getDefaultIncomeCategory();

		$taxableSupplyDate = $type === DocumentType::Proforma || !isset($v['taxableSupplyDate'])
			? null
			: Formats::parseDate(CompanyMapper::str($v['taxableSupplyDate']), 'taxableSupplyDate');
		if ($taxableSupplyDate !== null && $taxableSupplyDate > $issueDate) {
			$errors[] = new FieldError('taxableSupplyDate', 'invoice.issue.supply_after_issue');
		}
		$vatDay = $taxableSupplyDate ?? $issueDate;

		// kurz CZK za 1 jednotku: ručně, jinak ČNB k DUZP
		$exchangeRate = null;
		if ($currency !== 'CZK') {
			$exchangeRate = isset($v['exchangeRate']) ? BigDecimal::of(CompanyMapper::str($v['exchangeRate'])) : $this->rates->rate($currency, $vatDay);
			if (!$exchangeRate->isPositive()) {
				$errors[] = new FieldError('exchangeRate', 'positive');
			}
		}

		$items = [];
		$rawItems = is_array($v['items'] ?? null) ? $v['items'] : [];
		foreach (array_values($rawItems) as $i => $item) {
			/** @var array<string, mixed> $item */
			$quantity = BigDecimal::of(CompanyMapper::str($item['quantity'] ?? '1'));
			if (!$quantity->isPositive()) {
				$errors[] = new FieldError("items.$i.quantity", 'positive');
				continue;
			}
			$rate = CompanyMapper::strOrNull($item['vatRate'] ?? null);
			if ($rate !== null && $rate !== 'none' && !$this->vatRates->isValidAt($rate, $vatDay)) {
				$errors[] = new FieldError("items.$i.vatRate", 'vat.rate_invalid_at_date', [
					'rate' => $rate,
					'date' => $vatDay->format('j. n. Y'),
					'rates' => implode(', ', array_map(static fn($r) => $r->rate . ' %', $this->vatRates->at($vatDay))),
				]);
				continue;
			}
			$items[] = new ItemData(
				CompanyMapper::str($item['name']),
				$quantity,
				CompanyMapper::strOrNull($item['unit'] ?? null) ?? '-',
				Money::of(CompanyMapper::str($item['unitPrice']), $currency),
				isset($item['categoryId']) ? $this->category($company, $item['categoryId'], "items.$i.categoryId", $errors) : null,
				$rate === null || $rate === 'none' ? null : BigDecimal::of($rate),
				$rate === null,
			);
		}

		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}
		return new DraftData(
			contact: $contact,
			customer: $customer,
			issueDate: $issueDate,
			dueDate: $dueDate,
			paymentMethod: $method,
			bankAccount: $bankAccount,
			numberSeries: $series,
			variableSymbol: CompanyMapper::strOrNull($v['variableSymbol'] ?? null),
			constantSymbol: CompanyMapper::strOrNull($v['constantSymbol'] ?? null),
			specificSymbol: CompanyMapper::strOrNull($v['specificSymbol'] ?? null),
			noteBefore: CompanyMapper::strOrNull($v['noteBefore'] ?? null) ?? $company->getDefaultNoteBefore(),
			noteFooter: CompanyMapper::strOrNull($v['noteFooter'] ?? null) ?? $company->getDefaultNoteFooter(),
			items: $items,
			category: $category,
			currency: $currency,
			exchangeRate: $exchangeRate,
			periodFrom: $periodFrom,
			periodTo: $periodTo,
			taxableSupplyDate: $taxableSupplyDate,
			vatMode: isset($v['vatMode']) ? VatMode::from(CompanyMapper::str($v['vatMode'])) : null,
			exemptionReason: CompanyMapper::strOrNull($v['exemptionReason'] ?? null),
			correctionReason: $type === DocumentType::Correction ? CompanyMapper::strOrNull($v['correctionReason'] ?? null) : null,
		);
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
