<?php

declare(strict_types=1);

namespace App\Application\Contact;

use App\Application\Company\CompanyMapper;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Account\AccountRepository;
use App\Model\Contact\Contact;
use App\Model\Contact\ContactBankAccountData;
use App\Model\Contact\ContactData;
use App\Model\Contact\ContactRepository;
use App\Application\Shared\FieldError;
use App\Application\Shared\ValidationFailed;
use Sunfox\Spayd\Model\CzechAccount;
use Sunfox\Spayd\Utilities\IbanUtilities;


/** Založení (id = null) nebo úprava kontaktu. Vystavené doklady mají vlastní snapshot – změna je neovlivní. */
final class SaveContactHandler
{
	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly ContactRepository $contacts,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly ContactVatCheck $vatCheck,
	) {
	}


	/** @param array<mixed> $input */
	public function handle(TenantContext $ctx, ?int $id, array $input): ContactDto
	{
		$ctx->requireScope('contacts:write');
		$data = self::data(InputValidator::validate(ContactInputs::contact(), $input));
		return $this->transaction->run(function () use ($ctx, $id, $data): ContactDto {
			if ($id === null) {
				$contact = new Contact($this->accounts->get($ctx->accountId), $data);
				$this->contacts->add($contact);
			} else {
				$contact = $this->contacts->get($ctx->accountId, $id);
				$contact->update($data);
			}
			$this->transaction->flush();
			$this->audit->record($ctx, $id === null ? 'contact.created' : 'contact.updated', 'contact', $contact->getId());
			$this->vatCheck->check($ctx, $contact); // české DIČ → Registr plátců DPH (nedostupnost nic neblokuje)
			return ContactDto::from($contact);
		});
	}


	/** @param array<string, mixed> $v */
	private static function data(array $v): ContactData
	{
		return new ContactData(
			name: CompanyMapper::str($v['name']),
			ico: CompanyMapper::strOrNull($v['ico'] ?? null),
			dic: CompanyMapper::strOrNull($v['dic'] ?? null),
			address: CompanyMapper::address($v),
			email: CompanyMapper::strOrNull($v['email'] ?? null),
			phone: CompanyMapper::strOrNull($v['phone'] ?? null),
			defaultDueDays: isset($v['defaultDueDays']) ? (int) $v['defaultDueDays'] : null,
			note: CompanyMapper::strOrNull($v['note'] ?? null) ?? '',
			billingEmails: array_values(array_filter(array_map(static fn($e) => mb_strtolower(CompanyMapper::str($e)), (array) ($v['billingEmails'] ?? [])), static fn(string $e) => $e !== '')),
			bankAccounts: isset($v['bankAccounts']) ? self::bankAccounts((array) $v['bankAccounts']) : null,
			vatPayer: isset($v['vatPayer']) ? (bool) $v['vatPayer'] : null,
		);
	}


	/**
	 * @param array<mixed> $rows
	 * @return list<ContactBankAccountData>
	 */
	private static function bankAccounts(array $rows): array
	{
		$result = [];
		$errors = [];
		foreach (array_values($rows) as $i => $row) {
			/** @var array<string, mixed> $row */
			$number = CompanyMapper::strOrNull($row['accountNumber'] ?? null);
			$bankCode = CompanyMapper::strOrNull($row['bankCode'] ?? null);
			$iban = CompanyMapper::strOrNull($row['iban'] ?? null);
			if (($number === null) !== ($bankCode === null) || ($number === null && $iban === null)) {
				$errors[] = new FieldError("bankAccounts.$i.accountNumber", 'contact.bank_account_incomplete');
				continue;
			}
			// IBAN tuzemského účtu se dopočítá (QR platba přijatého dokladu)
			$iban ??= IbanUtilities::computeIbanFromBankAccount(new CzechAccount($number . '/' . $bankCode));
			$result[] = new ContactBankAccountData($number, $bankCode, $iban, CompanyMapper::strOrNull($row['bic'] ?? null),
				(bool) ($row['isDefault'] ?? false), CompanyMapper::strOrNull($row['note'] ?? null) ?? '');
		}
		if ($errors !== []) {
			throw new ValidationFailed($errors);
		}
		return $result;
	}
}
