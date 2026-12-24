<?php

declare(strict_types=1);

namespace App\Application\Recurring;

use App\Application\Company\CompanyMapper;
use App\Application\Schema\InputValidator;
use App\Application\Shared\FieldError;
use App\Application\Shared\Formats;
use App\Application\Shared\TenantContext;
use App\Application\Shared\ValidationFailed;
use App\Model\Company\Company;
use App\Model\Company\CompanyRepository;
use App\Model\Contact\ContactRepository;
use App\Model\Document\DocumentType;
use App\Model\Finance\FinanceCategory;
use App\Model\Finance\FinanceCategoryRepository;
use App\Model\NumberSeries\NumberSeriesRepository;
use App\Model\Document\VatMode;
use App\Model\Recurring\PeriodPlaceholders;
use App\Model\Recurring\RecurringDocumentData;
use App\Model\Recurring\RecurringIntervalUnit;
use App\Model\Recurring\RecurringIssueMode;
use App\Model\Recurring\RecurringItemData;
use App\Model\Shared\NotFound;
use Brick\Math\BigDecimal;


/** RecurringInputs::template() → RecurringDocumentData: validace, odkazy v rámci tenantu (cizí id = chyba pole). */
final class RecurringDocumentMapper
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly ContactRepository $contacts,
		private readonly NumberSeriesRepository $series,
		private readonly FinanceCategoryRepository $categories,
	) {
	}


	/** @param array<mixed> $input */
	public function map(TenantContext $ctx, Company $company, array $input): RecurringDocumentData
	{
		$v = InputValidator::validate(RecurringInputs::template(), $input);
		$errors = [];
		$find = static function (callable $load, string $field) use (&$errors): mixed {
			try {
				return $load();
			} catch (NotFound) {
				$errors[] = new FieldError($field, 'not_found');
				return null;
			}
		};

		$contact = $find(fn() => $this->contacts->get($ctx->accountId, (int) $v['contactId']), 'contactId');
		$outputType = DocumentType::from(CompanyMapper::str($v['outputType']));
		$series = isset($v['seriesId']) ? $find(fn() => $this->series->get($company->getId(), (int) $v['seriesId']), 'seriesId') : null;
		if ($series !== null && $series->getDocumentType() !== $outputType) {
			$errors[] = new FieldError('seriesId', 'series_type_mismatch');
		}
		$bankAccount = isset($v['bankAccountId']) ? $find(fn() => $this->companies->getBankAccount($company->getId(), (int) $v['bankAccountId']), 'bankAccountId') : null;
		$method = isset($v['paymentMethodId']) ? $find(fn() => $this->companies->getPaymentMethod($company->getId(), (int) $v['paymentMethodId']), 'paymentMethodId') : null;
		$category = isset($v['categoryId']) ? $find(fn() => $this->categories->get($company->getId(), (int) $v['categoryId']), 'categoryId') : null;
		$startsOn = Formats::parseDate(CompanyMapper::str($v['startsOn']), 'startsOn');
		$endsOn = isset($v['endsOn']) ? Formats::parseDate(CompanyMapper::str($v['endsOn']), 'endsOn') : null;
		if ($endsOn !== null && $endsOn < $startsOn) {
			$errors[] = new FieldError('endsOn', 'recurring_ends_before_start');
		}
		$noteBefore = CompanyMapper::strOrNull($v['noteBefore'] ?? null) ?? '';
		$noteFooter = CompanyMapper::strOrNull($v['noteFooter'] ?? null) ?? '';
		foreach (['noteBefore' => $noteBefore, 'noteFooter' => $noteFooter] as $field => $text) {
			if (PeriodPlaceholders::unknown($text) !== []) {
				$errors[] = new FieldError($field, 'unknown_placeholder', ['placeholder' => '{' . PeriodPlaceholders::unknown($text)[0] . '}']);
			}
		}

		$items = [];
		$rawItems = is_array($v['items'] ?? null) ? array_values($v['items']) : [];
		if ($rawItems === []) {
			$errors[] = new FieldError('items', 'required');
		}
		foreach ($rawItems as $i => $item) {
			/** @var array<string, mixed> $item */
			$name = CompanyMapper::str($item['name']);
			if (PeriodPlaceholders::unknown($name) !== []) {
				$errors[] = new FieldError("items.$i.name", 'unknown_placeholder', ['placeholder' => '{' . PeriodPlaceholders::unknown($name)[0] . '}']);
			}
			$quantity = BigDecimal::of(CompanyMapper::str($item['quantity'] ?? '1'));
			if (!$quantity->isPositive()) {
				$errors[] = new FieldError("items.$i.quantity", 'positive');
				continue;
			}
			/** @var FinanceCategory|null $itemCategory */
			$itemCategory = isset($item['categoryId']) ? $find(fn() => $this->categories->get($company->getId(), (int) (is_scalar($item['categoryId']) ? $item['categoryId'] : 0)), "items.$i.categoryId") : null;
			$items[] = new RecurringItemData($name, $quantity, CompanyMapper::strOrNull($item['unit'] ?? null) ?? '-', BigDecimal::of(CompanyMapper::str($item['unitPrice'])), $itemCategory,
				CompanyMapper::strOrNull($item['vatRate'] ?? null));
		}
		if ($errors !== [] || $contact === null) {
			throw new ValidationFailed($errors ?: [new FieldError('contactId', 'not_found')]);
		}
		return new RecurringDocumentData(
			name: CompanyMapper::str($v['name']),
			contact: $contact,
			outputType: $outputType,
			numberSeries: $series,
			currency: CompanyMapper::str($v['currency'] ?? $company->getDefaultCurrency()),
			bankAccount: $bankAccount,
			paymentMethod: $method,
			dueDays: isset($v['dueDays']) ? (int) $v['dueDays'] : ($contact->getDefaultDueDays() ?? $company->getDefaultDueDays()),
			noteBefore: $noteBefore,
			noteFooter: $noteFooter,
			category: $category,
			tags: array_values(array_map(static fn($t) => CompanyMapper::str($t), (array) ($v['tags'] ?? []))),
			constantSymbol: CompanyMapper::strOrNull($v['constantSymbol'] ?? null),
			specificSymbol: CompanyMapper::strOrNull($v['specificSymbol'] ?? null),
			intervalUnit: RecurringIntervalUnit::from(CompanyMapper::str($v['intervalUnit'] ?? 'month')),
			intervalCount: (int) ($v['intervalCount'] ?? 1),
			startsOn: $startsOn,
			endsOn: $endsOn,
			maxOccurrences: isset($v['maxOccurrences']) ? (int) $v['maxOccurrences'] : null,
			issueOffsetDays: (int) ($v['issueOffsetDays'] ?? 0),
			billInArrears: (bool) ($v['billInArrears'] ?? false),
			issueMode: RecurringIssueMode::from(CompanyMapper::str($v['issueMode'] ?? 'issue')),
			items: $items,
			vatMode: isset($v['vatMode']) ? VatMode::from(CompanyMapper::str($v['vatMode'])) : null,
		);
	}
}
