<?php

declare(strict_types=1);

namespace App\Adapter\Api;

use App\Adapter\Http\PsrBridge;
use App\Application\Pdf\PdfFile;
use App\Application\Schema\ObjectShape;
use App\Application\Schema\ScalarShape;
use App\Application\Shared\DownloadFile;
use App\Application\Shared\TenantContext;
use App\Infrastructure\Api\IdempotencyStore;
use App\Infrastructure\OAuth\BearerAuthenticator;
use App\Model\Audit\AuditChannel;
use League\OAuth2\Server\Exception\OAuthServerException;
use Nette\Application\IPresenter;
use Nette\Application\Request;
use Nette\Application\Response;
use Nette\Application\Responses\CallbackResponse;
use Nette\Http\IRequest;
use Nette\Http\IResponse;
use Nette\Utils\Json;
use Nette\Utils\JsonException;
use Tracy\ILogger;


/**
 * REST API /api/v1: Bearer JWT z OAuth, JSON (částky jako řetězce, data ISO 8601), chyby RFC 9457.
 * Jen mapuje HTTP ↔ operace z ApiOperations; logika je ve službách.
 */
final class RestPresenter implements IPresenter
{
	public function __construct(
		private readonly IRequest $httpRequest,
		private readonly IResponse $httpResponse,
		private readonly PsrBridge $psr,
		private readonly ApiOperations $operations,
		private readonly BearerAuthenticator $auth,
		private readonly ProblemMapper $problems,
		private readonly IdempotencyStore $idempotency,
		private readonly OpenApiGenerator $openApi,
		private readonly ILogger $logger,
	) {
	}


	public function run(Request $request): Response
	{
		$path = '/' . trim((string) $request->getParameter('path'), '/');
		$method = $this->httpRequest->getMethod();
		if ($path === '/openapi.json' && $method === 'GET') {
			return $this->json(200, $this->openApi->generate(rtrim($this->httpRequest->getUrl()->getBaseUrl(), '/')));
		}

		$operation = null;
		$params = [];
		foreach ($this->operations->all() as $candidate) {
			$match = $candidate->match($method, $path);
			if ($match !== null) {
				[$operation, $params] = [$candidate, $candidate->castParams($match)];
				break;
			}
		}
		if ($operation === null) {
			return $this->problem(ProblemMapper::simple(404, 'not-found', 'Endpoint neexistuje.', "$method $path"));
		}
		if (PsrBridge::bodyTooLarge($this->httpRequest)) {
			return $this->problem(ProblemMapper::simple(413, 'payload-too-large', 'Tělo požadavku je příliš velké.', sprintf('Nejvýš %d MB.', PsrBridge::MaxBodyBytes >> 20)));
		}

		try {
			$ctx = $this->auth->authenticate($this->psr->toPsr($this->httpRequest), AuditChannel::Api);
		} catch (OAuthServerException $e) {
			$this->httpResponse->setHeader('WWW-Authenticate', sprintf(
				'Bearer realm="api", error="invalid_token", resource_metadata="%s/.well-known/oauth-protected-resource/api/v1"',
				rtrim($this->httpRequest->getUrl()->getBaseUrl(), '/'),
			));
			return $this->problem(ProblemMapper::simple(401, 'unauthorized', 'Chybí nebo je neplatný přístupový token.', $e->getHint() ?? $e->getMessage()));
		}

		try {
			$input = $method === 'GET' || $method === 'DELETE' ? $this->httpRequest->getQuery() : $this->body();
		} catch (JsonException) {
			return $this->problem(ProblemMapper::simple(400, 'bad-request', 'Tělo požadavku není platný JSON.'));
		}
		$input = self::normalizeQuery($input, $method, $operation->input);

		$key = $operation->idempotencyKey ? $this->httpRequest->getHeader('Idempotency-Key') : null;
		$hash = hash('sha256', $method . ' ' . $path . ' ' . (string) $this->httpRequest->getRawBody());
		if ($key !== null && $key !== '') {
			// klíč platí jen pro stejného klienta, uživatele a scopes tokenu – uložená odpověď se vrací bez volání služby
			// (a tedy bez kontroly scope), jiný klient účtu ji nesmí dostat
			$key = self::idempotencyScope($ctx, $key);
			$stored = $this->idempotency->find($ctx->accountId, $key, $hash);
			if ($stored !== null) {
				return $stored['conflict']
					? $this->problem(ProblemMapper::simple(422, 'idempotency-key-reused', 'Idempotency-Key byl použit s jiným požadavkem.'))
					: $this->json($stored['status'], $stored['body'], replay: true);
			}
		}

		try {
			$result = ($operation->handler)($ctx, $params, $input);
		} catch (\Throwable $e) {
			$mapped = $this->problems->map($e);
			if ($mapped === null) {
				$this->logger->log($e, ILogger::EXCEPTION);
				$mapped = ProblemMapper::simple(500, 'server-error', 'Chyba serveru.');
			}
			return $this->problem($mapped);
		}

		if ($result instanceof PdfFile) {
			return new CallbackResponse(static function (IRequest $rq, IResponse $response) use ($result): void {
				$response->setContentType('application/pdf');
				$response->setHeader('Content-Disposition', 'attachment; filename="' . addcslashes($result->filename, '"\\') . '"');
				echo $result->content;
			});
		}
		if ($result instanceof DownloadFile) {
			return new CallbackResponse(static function (IRequest $rq, IResponse $response) use ($result): void {
				$response->setContentType($result->mimeType);
				$response->setHeader('Content-Disposition', 'attachment; filename="' . addcslashes($result->filename, '"\\') . '"');
				echo $result->content;
			});
		}
		$body = ResultSerializer::toArray($result);
		if ($key !== null && $key !== '') {
			$this->idempotency->save($ctx->accountId, $key, $hash, $operation->status, $body);
		}
		return $operation->status === 204 ? $this->json(204, null) : $this->json($operation->status, $body);
	}


	private static function idempotencyScope(TenantContext $ctx, string $key): string
	{
		$scopes = $ctx->scopes ?? [];
		sort($scopes);
		return hash('sha256', implode("\0", [$ctx->oauthClientId ?? '-', (string) ($ctx->userId ?? '-'), implode(' ', $scopes), $key]));
	}


	/** @return array<mixed> */
	private function body(): array
	{
		$raw = trim((string) $this->httpRequest->getRawBody());
		if ($raw === '') {
			return [];
		}
		$data = Json::decode($raw, forceArrays: true);
		if (!is_array($data)) {
			throw new JsonException('Tělo musí být JSON objekt.');
		}
		return $data;
	}


	/**
	 * Parametry query (GET, DELETE) jsou vždy řetězce – převedou se podle schématu vstupu operace: celé číslo
	 * („-12“ → -12), logická hodnota (true/false/1/0/yes/no), prázdná hodnota u čísla či logické hodnoty = neuvedeno.
	 * Co převést nejde, zůstane řetězcem a validace ho odmítne s chybou pole.
	 * @param array<mixed> $input
	 * @return array<mixed>
	 */
	private static function normalizeQuery(array $input, string $method, ?ObjectShape $shape): array
	{
		if (($method !== 'GET' && $method !== 'DELETE') || $shape === null) {
			return $input;
		}
		$fields = $shape->getFields();
		foreach ($input as $key => $value) {
			$field = $fields[$key] ?? null;
			if (!is_string($value) || !$field instanceof ScalarShape || !in_array($field->getType(), ['int', 'bool'], true)) {
				continue;
			}
			if (trim($value) === '') {
				unset($input[$key]);
			} elseif ($field->getType() === 'int' && preg_match('~^\s*-?\d{1,18}\s*$~D', $value) === 1) {
				$input[$key] = (int) trim($value);
			} elseif ($field->getType() === 'bool') {
				$input[$key] = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? $value;
			}
		}
		return $input;
	}


	/** @param array{status: int, problem: array<string, mixed>} $problem */
	private function problem(array $problem): Response
	{
		return $this->json($problem['status'], $problem['problem'], 'application/problem+json');
	}


	private function json(int $status, mixed $body, string $contentType = 'application/json', bool $replay = false): Response
	{
		return new CallbackResponse(static function (IRequest $rq, IResponse $response) use ($status, $body, $contentType, $replay): void {
			$response->setCode($status);
			$response->setHeader('Cache-Control', 'no-store');
			if ($replay) {
				$response->setHeader('Idempotent-Replayed', 'true');
			}
			if ($status !== 204) {
				$response->setContentType($contentType, 'utf-8');
				echo Json::encode($body, pretty: true);
			}
		});
	}
}
