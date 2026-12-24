<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\Document\Document;
use App\Model\Document\DocumentCalculator;


/**
 * Náhled součtů konceptu bez uložení: stejný mapper vstupu, stejné validace a stejný
 * výpočet (DocumentCalculator, režim DPH podle stavu k DUZP) jako create_invoice_draft, doklad se jen sestaví v paměti
 * a nic se neuloží ani neaudituje. Pro živý součet v editoru a dotaz „kolik bude DPH“ přes MCP.
 */
final class PreviewInvoiceTotalsQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly InvoiceDraftMapper $mapper,
		private readonly DocumentCalculator $calculator,
	) {
	}


	/** @param array<mixed> $input InvoiceInputs::invoice() */
	public function handle(TenantContext $ctx, array $input, IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): InvoiceTotalsDto
	{
		$ctx->requireScope('invoices:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$data = $this->mapper->map($ctx, $company, $input, $kind->documentType());
		$document = new Document($company, $kind->documentType(), null, $data, $this->calculator);
		return InvoiceTotalsDto::from($document, $company->vatStatusAt($document->vatDecisiveDate()));
	}
}
