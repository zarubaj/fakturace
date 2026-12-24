<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Company\CompanyDto;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;


/** Nastavení výzev k úhradě firmy: automatické vystavení faktury po úplné úhradě výzvy. */
final class SaveProformaSettingsHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @param array<mixed> $input InvoiceInputs::proformaSettings() */
	public function handle(TenantContext $ctx, array $input): CompanyDto
	{
		$ctx->requireAnyScope('invoices:write', 'settings:write');
		$v = InputValidator::validate(InvoiceInputs::proformaSettings(), $input);
		return $this->transaction->run(function () use ($ctx, $v): CompanyDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$company->setProformaAutoInvoice((bool) $v['autoInvoice']);
			$company->setProformaAutoSendInvoice((bool) $v['autoSendInvoice']);
			$this->audit->record($ctx, 'proforma.settings_updated', 'company', $company->getId(), [
				'autoInvoice' => (bool) $v['autoInvoice'],
				'autoSendInvoice' => (bool) $v['autoSendInvoice'],
			]);
			return CompanyDto::from($company);
		});
	}
}
