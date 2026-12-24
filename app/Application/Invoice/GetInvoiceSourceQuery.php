<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Shared\DownloadFile;
use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentRepository;
use App\Model\File\FileStorage;
use App\Model\Shared\NotFound;


/** Původní soubor importované faktury (ISDOC …), ze kterého doklad vznikl při migraci. */
final class GetInvoiceSourceQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly FileStorage $storage,
	) {
	}


	/** @throws NotFound doklad nemá původní soubor (nevznikl importem) nebo soubor chybí v úložišti */
	public function handle(TenantContext $ctx, int $id): DownloadFile
	{
		$ctx->requireScope('invoices:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$file = $this->documents->get($company->getId(), $id)->getSourceFile() ?? throw NotFound::entity('invoice_source', $id);
		$content = $this->storage->read($file->getPath()) ?? throw NotFound::entity('invoice_source', $id);
		return new DownloadFile($file->getFilename(), $file->getMime(), $content);
	}
}
