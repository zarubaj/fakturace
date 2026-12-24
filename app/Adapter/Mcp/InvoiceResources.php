<?php

declare(strict_types=1);

namespace App\Adapter\Mcp;

use App\Application\Invoice\GetInvoiceQuery;
use App\Application\Pdf\GetInvoicePdfQuery;
use App\Application\Shared\TenantContext;
use Mcp\Schema\Content\BlobResourceContents;
use Mcp\Schema\Content\TextResourceContents;
use Mcp\Server\ClientGateway;
use Mcp\Server\Handler\ResourceTemplateHandlerInterface;
use Nette\Utils\Json;


/** Resources invoice://{companyId}/{documentId} (JSON) a invoice-pdf://{companyId}/{documentId} (PDF). */
final class InvoiceResources implements ResourceTemplateHandlerInterface
{
	public function __construct(
		private readonly bool $pdf,
		private readonly TenantContext $ctx,
		private readonly GetInvoiceQuery $invoices,
		private readonly GetInvoicePdfQuery $pdfs,
	) {
	}


	public function read(string $uri, array $variables, ClientGateway $gateway): mixed
	{
		$ctx = $this->ctx->withCompany((int) ($variables['companyId'] ?? 0));
		$id = (int) ($variables['documentId'] ?? 0);
		if ($this->pdf) {
			$file = $this->pdfs->handle($ctx, $id);
			return new BlobResourceContents($uri, 'application/pdf', base64_encode($file->content));
		}
		return new TextResourceContents($uri, 'application/json', Json::encode($this->invoices->handle($ctx, $id)->toArray(), pretty: true));
	}
}
