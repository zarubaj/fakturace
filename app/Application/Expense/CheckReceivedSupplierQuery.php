<?php

declare(strict_types=1);

namespace App\Application\Expense;

use App\Application\Registry\VatPayerRegistry;
use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\Company\VatStatus;
use App\Model\Document\DocumentDirection;
use App\Model\Document\DocumentRepository;
use App\Model\Shared\DomainError;


/**
 * Ručení za DPH u přijatého dokladu: jen když je firma k DUZP plátcem a dodavatel má české DIČ. Registr se ptá
 * s cache 24 h; nedostupnost = neověřeno, nikdy chyba.
 */
final class CheckReceivedSupplierQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly VatPayerRegistry $registry,
	) {
	}


	public function handle(TenantContext $ctx, int $id): SupplierVatCheckDto
	{
		$ctx->requireScope('expenses:read');
		// firma musí patřit účtu z kontextu (companyId z URL / tokenu) – jinak NotFound
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$document = $this->documents->get($company->getId(), $id, DocumentDirection::Received);
		if ($document->getCompany()->vatStatusAt($document->vatDecisiveDate()) !== VatStatus::Payer) {
			return new SupplierVatCheckDto(false, skipped: 'not_payer_company');
		}
		$dic = strtoupper(str_replace(' ', '', (string) $document->getSupplier()->dic));
		if (!preg_match('~^CZ\d{8,10}$~D', $dic)) {
			return new SupplierVatCheckDto(false, skipped: 'no_dic');
		}
		try {
			$subject = $this->registry->findByDic($dic);
		} catch (DomainError) {
			return new SupplierVatCheckDto(false, skipped: 'unavailable');
		}
		$warnings = [];
		if (!$subject->isPayer()) {
			$warnings[] = 'not_payer';
		}
		if ($subject->unreliable) {
			$warnings[] = 'unreliable';
		}
		$bank = $document->getSupplierBank();
		if ($subject->isPayer() && ($bank->accountNumber !== null || $bank->iban !== null)) {
			$published = array_map(self::normalize(...), $subject->bankAccounts);
			$ours = array_filter([
				$bank->accountNumber !== null && $bank->bankCode !== null ? self::normalize($bank->accountNumber . '/' . $bank->bankCode) : null,
				$bank->iban !== null ? self::normalize($bank->iban) : null,
			]);
			if (array_intersect($ours, $published) === []) {
				$warnings[] = 'account_not_published';
			}
		}
		return new SupplierVatCheckDto(true, $warnings, $subject->unreliableSince);
	}


	/** „000019-0003328001/0710“ i „19-3328001/0710“ → stejný tvar; IBAN bez mezer */
	private static function normalize(string $account): string
	{
		$account = strtoupper(str_replace(' ', '', $account));
		if (!preg_match('~^(?:(\d+)-)?(\d+)/(\d{4})$~D', $account, $m)) {
			return $account;
		}
		$prefix = ltrim($m[1], '0');
		return ($prefix !== '' ? $prefix . '-' : '') . ltrim($m[2], '0') . '/' . $m[3];
	}
}
