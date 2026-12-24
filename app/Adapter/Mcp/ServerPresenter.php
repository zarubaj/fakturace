<?php

declare(strict_types=1);

namespace App\Adapter\Mcp;

use App\Adapter\Api\ApiOperations;
use App\Adapter\Api\ProblemMapper;
use App\Adapter\Http\PsrBridge;
use App\Adapter\Http\PsrResponse;
use App\Application\Invoice\GetInvoiceQuery;
use App\Application\Pdf\GetInvoicePdfQuery;
use App\Application\Shared\TenantContext;
use App\Infrastructure\Network\AllowedHosts;
use App\Infrastructure\OAuth\BearerAuthenticator;
use App\Model\Audit\AuditChannel;
use League\OAuth2\Server\Exception\OAuthServerException;
use Mcp\Schema\ResourceTemplate;
use Mcp\Schema\Tool;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Server;
use Mcp\Server\Session\FileSessionStore;
use Mcp\Server\Transport\Http\Middleware\CorsMiddleware;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\StreamableHttpTransport;
use Nette\Application\IPresenter;
use Nette\Application\Request;
use Nette\Application\Response;
use Nette\Http\IRequest;
use Nette\Localization\Translator;
use Tracy\ILogger;


/**
 * MCP server (Streamable HTTP) na /mcp. Veškeré API mcp/sdk (před 1.0) je zapouzdřené v app/Adapter/Mcp;
 * tools = operace z ApiOperations (stejné služby jako REST a UI), OAuth podle /.well-known metadat.
 */
final class ServerPresenter implements IPresenter
{
	public function __construct(
		private readonly IRequest $httpRequest,
		private readonly PsrBridge $psr,
		private readonly BearerAuthenticator $auth,
		private readonly ApiOperations $operations,
		private readonly ProblemMapper $problems,
		private readonly GetInvoiceQuery $invoices,
		private readonly GetInvoicePdfQuery $pdfs,
		private readonly Translator $translator,
		private readonly ILogger $logger,
		private readonly string $sessionDir,
		private readonly AllowedHosts $hosts = new AllowedHosts,
	) {
	}


	public function run(Request $request): Response
	{
		if (PsrBridge::bodyTooLarge($this->httpRequest)) {
			return new PsrResponse($this->psr->json(['error' => 'payload_too_large', 'error_description' => 'Tělo požadavku je příliš velké.'], 413));
		}
		$psrRequest = $this->psr->toPsr($this->httpRequest);
		$base = rtrim($this->httpRequest->getUrl()->getBaseUrl(), '/');
		try {
			$ctx = $this->auth->authenticate($psrRequest, AuditChannel::Mcp);
		} catch (OAuthServerException $e) {
			// MCP klient z WWW-Authenticate najde metadata chráněného zdroje a autorizační server
			return new PsrResponse($this->psr->json(['error' => 'invalid_token', 'error_description' => $e->getHint() ?? $e->getMessage()], 401)
				->withHeader('WWW-Authenticate', sprintf('Bearer resource_metadata="%s/.well-known/oauth-protected-resource/mcp"', $base)));
		}

		$server = $this->buildServer($ctx);
		// mcp/sdk 0.10 váže MCP session na principal, který ji otevřel – jiný token stejného uživatele (nebo jiný
		// klient) dostane na cizí Mcp-Session-Id 404
		$principal = sprintf('account:%d/user:%s/client:%s', $ctx->accountId, $ctx->userId ?? '-', $ctx->oauthClientId ?? '-');
		$transport = new StreamableHttpTransport(
			$psrRequest->withAttribute(StreamableHttpTransport::PRINCIPAL_ATTRIBUTE, $principal),
			$this->psr->factory(),
			$this->psr->factory(),
			null,
			[new CorsMiddleware, new DnsRebindingProtectionMiddleware($this->hosts->forMcp($this->httpRequest->getUrl()->getHost()))],
		);
		return new PsrResponse($server->run($transport));
	}


	public function buildServer(TenantContext $ctx): Server
	{
		$builder = Server::builder()
			->setServerInfo('Fakturace', '1.0.0')
			// všechny tools na jedné stránce (výchozí limit SDK je 50; klienti stránkování často ignorují)
			->setPaginationLimit(500)
			->setInstructions((string) $this->translator->translate('mcp.server.instructions'))
			->setSession(new FileSessionStore($this->sessionDir));
		foreach ($this->operations->all() as $operation) {
			if (!$operation->mcp) {
				continue;
			}
			$builder->add(
				new Tool(
					$operation->name,
					null,
					$operation->argumentsSchema(),
					(string) $this->translator->translate('mcp.tools.' . $operation->name),
					new ToolAnnotations(
						readOnlyHint: $operation->readOnly,
						destructiveHint: $operation->destructive,
						idempotentHint: $operation->readOnly,
						openWorldHint: false,
					),
				),
				new OperationTool($operation, $ctx, $this->problems, $this->logger),
			);
		}
		$builder->add(
			new ResourceTemplate('invoice://{companyId}/{documentId}', 'invoice', null, (string) $this->translator->translate('mcp.resources.invoice'), 'application/json'),
			new InvoiceResources(false, $ctx, $this->invoices, $this->pdfs),
		);
		$builder->add(
			new ResourceTemplate('invoice-pdf://{companyId}/{documentId}', 'invoice-pdf', null, (string) $this->translator->translate('mcp.resources.invoice_pdf'), 'application/pdf'),
			new InvoiceResources(true, $ctx, $this->invoices, $this->pdfs),
		);
		return $builder->build();
	}
}
