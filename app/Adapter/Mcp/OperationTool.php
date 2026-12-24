<?php

declare(strict_types=1);

namespace App\Adapter\Mcp;

use App\Adapter\Api\Operation;
use App\Adapter\Api\ProblemMapper;
use App\Adapter\Api\ResultSerializer;
use App\Application\Pdf\PdfFile;
use App\Application\Shared\DownloadFile;
use App\Application\Schema\ObjectShape;
use App\Application\Shared\TenantContext;
use Mcp\Schema\Content\BlobResourceContents;
use Mcp\Schema\Content\EmbeddedResource;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Server\ClientGateway;
use Mcp\Server\Handler\ToolHandlerInterface;
use Tracy\ILogger;


/** MCP tool = operace z ApiOperations: argumenty = parametry cesty + vstup služby, výsledek JSON (structuredContent). */
final class OperationTool implements ToolHandlerInterface
{
	public function __construct(
		private readonly Operation $operation,
		private readonly TenantContext $ctx,
		private readonly ProblemMapper $problems,
		private readonly ILogger $logger,
	) {
	}


	public function execute(array $arguments, ClientGateway $gateway): mixed
	{
		$arguments = self::toArrays($arguments);
		$params = $this->operation->castParams($arguments);
		foreach ($this->operation->pathParams as $name) {
			unset($arguments[$name]);
		}
		$input = $this->operation->input instanceof ObjectShape
			? array_intersect_key($arguments, $this->operation->input->getFields())
			: [];
		try {
			$result = ($this->operation->handler)($this->ctx, $params, $input);
		} catch (\Throwable $e) {
			$mapped = $this->problems->map($e);
			if ($mapped === null) {
				$this->logger->log($e, ILogger::EXCEPTION);
				$mapped = ProblemMapper::simple(500, 'server-error', 'Chyba serveru.');
			}
			return new CallToolResult([new TextContent($mapped['problem'])], isError: true, structuredContent: $mapped['problem']);
		}

		if ($result instanceof PdfFile) {
			$uri = sprintf('invoice-pdf://%d/%d', $params['companyId'], $params['id']);
			return new CallToolResult([
				new TextContent($result->filename),
				new EmbeddedResource(new BlobResourceContents($uri, 'application/pdf', base64_encode($result->content))),
			]);
		}
		if ($result instanceof DownloadFile) {
			// soubor bez dokladu (export peněžního deníku) nemá id
			$uri = sprintf('invoice-source://%d/%s', $params['companyId'] ?? 0, $params['id'] ?? 'export');
			return new CallToolResult([
				new TextContent($result->filename),
				new EmbeddedResource(new BlobResourceContents($uri, $result->mimeType, base64_encode($result->content))),
			]);
		}
		$data = ResultSerializer::toArray($result) ?? ['ok' => true];
		// structuredContent musí být objekt – seznam se zabalí
		$structured = is_array($data) && array_is_list($data) ? ['items' => $data] : $data;
		return new CallToolResult([new TextContent($structured)], structuredContent: $structured);
	}


	/**
	 * mcp/sdk 0.10 předává vnořené JSON objekty argumentů jako \stdClass (zachovává typy JSON); vstup služeb
	 * (Shape) pracuje s poli, proto se objekty na všech úrovních převedou na asociativní pole.
	 *
	 * @param array<string, mixed> $arguments
	 * @return array<string, mixed>
	 */
	private static function toArrays(array $arguments): array
	{
		$convert = static function (mixed $value) use (&$convert): mixed {
			if ($value instanceof \stdClass) {
				$value = get_object_vars($value);
			}
			return is_array($value) ? array_map($convert, $value) : $value;
		};
		/** @var array<string, mixed> */
		return $convert($arguments);
	}
}
