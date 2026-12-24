<?php

declare(strict_types=1);

namespace App\Application\Pdf;

use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Application\Invoice\IssuedDocumentKind;
use App\Model\Document\DocumentRepository;


/** PDF faktury ke stažení: archivovaná verze, u konceptu náhled s vodoznakem (neukládá se). */
final class GetInvoicePdfQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly InvoicePdfService $pdf,
	) {
	}


	public function handle(TenantContext $ctx, int $id, IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): PdfFile
	{
		$ctx->requireScope('invoices:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return $this->pdf->archived($this->documents->get($company->getId(), $id, type: $kind->documentType()));
	}
}
