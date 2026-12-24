<?php

declare(strict_types=1);

namespace App\Application\Company;

use App\Application\Shared\FieldError;
use App\Application\Shared\ValidationFailed;
use App\Model\Company\AccountType;
use App\Model\Company\BankAccountData;
use App\Model\Company\Company;
use App\Model\Company\CompanyData;
use App\Model\Company\LegalForm;
use App\Model\Company\PaymentMethodCode;
use App\Model\Company\PaymentMethodData;
use App\Model\Shared\Address;
use App\Model\Shared\Rounding;
use Sunfox\Spayd\Model\CzechAccount;
use Sunfox\Spayd\Utilities\IbanUtilities;


/** Validovaný vstup (pole) → doménová data. */
final class CompanyMapper
{
	/** @param array<string, mixed> $v */
	public static function companyData(array $v): CompanyData
	{
		return new CompanyData(
			name: self::str($v['name']),
			legalForm: LegalForm::from(self::str($v['legalForm'] ?? 'individual')),
			ico: self::strOrNull($v['ico'] ?? null),
			dic: self::strOrNull($v['dic'] ?? null),
			address: self::address($v),
			registryText: self::strOrNull($v['registryText'] ?? null) ?? Company::DefaultRegistryText,
			email: self::strOrNull($v['email'] ?? null),
			phone: self::strOrNull($v['phone'] ?? null),
			web: self::strOrNull($v['web'] ?? null),
			defaultDueDays: (int) ($v['defaultDueDays'] ?? 14),
			defaultNoteBefore: self::strOrNull($v['defaultNoteBefore'] ?? null) ?? '',
			defaultNoteFooter: self::strOrNull($v['defaultNoteFooter'] ?? null) ?? '',
		);
	}


	/** @param array<string, mixed> $v */
	public static function address(array $v): Address
	{
		return new Address(
			self::strOrNull($v['street'] ?? null) ?? '',
			self::strOrNull($v['city'] ?? null) ?? '',
			self::strOrNull($v['zip'] ?? null) ?? '',
			self::strOrNull($v['country'] ?? null) ?? 'CZ',
		);
	}


	/** @param array<string, mixed> $v */
	public static function bankAccountData(array $v): BankAccountData
	{
		$type = AccountType::from(self::str($v['type'] ?? 'bank'));
		$accountNumber = self::strOrNull($v['accountNumber'] ?? null);
		$bankCode = self::strOrNull($v['bankCode'] ?? null);
		if ($type === AccountType::Bank && ($accountNumber === null || $bankCode === null)) {
			throw new ValidationFailed(array_map(
				static fn(string $field) => new FieldError($field, 'required'),
				array_keys(array_filter(['accountNumber' => $accountNumber, 'bankCode' => $bankCode], static fn($x) => $x === null)),
			));
		}
		// IBAN se dopočítá z čísla účtu a kódu banky, pokud ho uživatel nezadá
		$iban = self::strOrNull($v['iban'] ?? null)
			?? ($accountNumber !== null && $bankCode !== null ? IbanUtilities::computeIbanFromBankAccount(new CzechAccount($accountNumber . '/' . $bankCode)) : null);
		return new BankAccountData(
			name: self::str($v['name']),
			accountNumber: $accountNumber,
			bankCode: $bankCode,
			iban: $iban,
			bic: self::strOrNull($v['bic'] ?? null),
			currency: self::str($v['currency'] ?? 'CZK'),
			isDefault: (bool) ($v['isDefault'] ?? false),
			active: (bool) ($v['active'] ?? true),
			sortOrder: (int) ($v['sortOrder'] ?? 0),
			pairingEnabled: (bool) ($v['pairingEnabled'] ?? false),
			type: $type,
		);
	}


	/** @param array<string, mixed> $v */
	public static function paymentMethodData(array $v): PaymentMethodData
	{
		return new PaymentMethodData(
			code: PaymentMethodCode::from(self::str($v['code'])),
			label: self::str($v['label']),
			rounding: Rounding::from(self::str($v['rounding'] ?? 'none')),
			showBankDetails: (bool) ($v['showBankDetails'] ?? false),
			showQr: (bool) ($v['showQr'] ?? false),
			isDefault: (bool) ($v['isDefault'] ?? false),
			active: (bool) ($v['active'] ?? true),
		);
	}


	public static function str(mixed $value): string
	{
		return is_scalar($value) ? (string) $value : '';
	}


	public static function strOrNull(mixed $value): ?string
	{
		return $value === null || $value === '' ? null : self::str($value);
	}
}
