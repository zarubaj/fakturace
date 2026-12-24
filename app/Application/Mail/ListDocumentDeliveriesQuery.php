<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Invoice\IssuedDocumentKind;
use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentRepository;
use App\Model\Mail\MailRepository;


/** Historie odeslání dokladu (bez těl e-mailů); detail jednoho záznamu s tělem. */
final class ListDocumentDeliveriesQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly MailRepository $mail,
	) {
	}


	/**
	 * @param bool $withBody i těla e-mailů (detail faktury – dialogy s odeslaným obsahem)
	 * @return list<DocumentDeliveryDto> od nejnovějšího
	 */
	public function handle(TenantContext $ctx, int $documentId, bool $withBody = false, IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): array
	{
		$ctx->requireScope('invoices:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$document = $this->documents->get($company->getId(), $documentId, type: $kind->documentType());
		return array_map(static fn($d) => DocumentDeliveryDto::from($d, $withBody), $this->mail->listDeliveries($document->getId()));
	}


	public function get(TenantContext $ctx, int $documentId, int $deliveryId, IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): DocumentDeliveryDto
	{
		$ctx->requireScope('invoices:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$document = $this->documents->get($company->getId(), $documentId, type: $kind->documentType());
		return DocumentDeliveryDto::from($this->mail->getDelivery($document->getId(), $deliveryId), withBody: true);
	}
}
