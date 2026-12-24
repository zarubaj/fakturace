<?php

declare(strict_types=1);

namespace App\Model\Company;

use App\Model\Finance\FinanceCategory;
use App\Model\Finance\FinanceCategoryDefaults;
use App\Model\NumberSeries\NumberSeries;
use App\Model\Shared\Rounding;


/** Výchozí číselníky nové firmy: jednotky, způsoby úhrady (převod, hotovost), řady FV (vydané) a PF (přijaté), kategorie příjmů a výdajů. */
final class CompanyDefaults
{
	/** @return list<Unit|PaymentMethod|NumberSeries|FinanceCategory> entity k uložení */
	public static function create(Company $company): array
	{
		$entities = [];
		$order = 0;
		foreach (Unit::Defaults as $code => $label) {
			$entities[] = new Unit($company, $code, $label, $order++);
		}
		$entities[] = new PaymentMethod($company, new PaymentMethodData(
			PaymentMethodCode::Transfer, 'Převodem', Rounding::None, showBankDetails: true, showQr: true, isDefault: true,
		));
		$entities[] = new PaymentMethod($company, new PaymentMethodData(
			PaymentMethodCode::Cash, 'Hotově', Rounding::WholeCurrency, showBankDetails: false, showQr: false,
		));
		$entities[] = NumberSeries::defaultInvoiceSeries($company);
		$entities[] = NumberSeries::defaultReceivedSeries($company);
		$entities[] = NumberSeries::defaultProformaSeries($company);
		$entities[] = NumberSeries::defaultCorrectionSeries($company);
		foreach (FinanceCategoryDefaults::create($company) as $category) {
			$entities[] = $category;
			if ($category->getCode() === FinanceCategoryDefaults::ServicesSale) {
				$company->setDefaultCategories($category, null);
			}
		}
		return $entities;
	}
}
