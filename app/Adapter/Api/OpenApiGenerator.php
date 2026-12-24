<?php

declare(strict_types=1);

namespace App\Adapter\Api;

use App\Application\Shared\Dto;
use App\Application\Shared\ListOf;
use Nette\Localization\Translator;


/** OpenAPI 3.1 z registru operací (vstupy ze Shape, výstupy reflexí DTO s #[ListOf]). */
final class OpenApiGenerator
{
	/** @var array<string, array<string, mixed>> */
	private array $schemas = [];


	public function __construct(
		private readonly ApiOperations $operations,
		private readonly Translator $translator,
	) {
	}


	/** @return array<string, mixed> */
	public function generate(string $baseUrl): array
	{
		$this->schemas = [];
		$paths = [];
		foreach ($this->operations->all() as $op) {
			$parameters = array_map(static fn(string $p) => ['name' => $p, 'in' => 'path', 'required' => true, 'schema' => $op->paramSchema($p)], $op->pathParams);
			$item = [
				'operationId' => $op->name,
				'summary' => (string) $this->translator->translate('mcp.tools.' . $op->name),
				'security' => [['oauth2' => []]],
			];
			if ($op->input !== null) {
				$schema = $op->input->toJsonSchema();
				if ($op->method === 'GET') {
					$required = (array) ($schema['required'] ?? []);
					foreach ((array) $schema['properties'] as $name => $prop) {
						$parameters[] = ['name' => $name, 'in' => 'query', 'required' => in_array($name, $required, true), 'schema' => $prop];
					}
				} else {
					$item['requestBody'] = ['required' => true, 'content' => ['application/json' => ['schema' => $schema]]];
				}
			}
			if ($op->idempotencyKey) {
				$parameters[] = ['name' => 'Idempotency-Key', 'in' => 'header', 'required' => false, 'schema' => ['type' => 'string', 'maxLength' => 255]];
			}
			$item['parameters'] = $parameters;
			$item['responses'] = [
				(string) $op->status => $this->response($op),
				'401' => ['$ref' => '#/components/responses/Problem'],
				'403' => ['$ref' => '#/components/responses/Problem'],
				'404' => ['$ref' => '#/components/responses/Problem'],
				'409' => ['$ref' => '#/components/responses/Problem'],
				'422' => ['$ref' => '#/components/responses/Problem'],
			];
			$paths['/api/v1' . $op->path][strtolower($op->method)] = $item;
		}

		return [
			'openapi' => '3.1.0',
			'info' => ['title' => 'Fakturace API', 'version' => '1.0.0', 'description' => 'REST API nad stejnými službami jako UI a MCP. Částky jako řetězce, data ISO 8601, chyby RFC 9457.'],
			'servers' => [['url' => $baseUrl]],
			'paths' => $paths,
			'components' => [
				'schemas' => $this->schemas + ['Problem' => [
					'type' => 'object',
					'properties' => [
						'type' => ['type' => 'string'], 'title' => ['type' => 'string'], 'status' => ['type' => 'integer'],
						'code' => ['type' => 'string'], 'detail' => ['type' => 'string'],
						'errors' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
							'field' => ['type' => 'string'], 'code' => ['type' => 'string'], 'message' => ['type' => 'string'],
						]]],
					],
				]],
				'responses' => ['Problem' => ['description' => 'Chyba (RFC 9457)', 'content' => ['application/problem+json' => ['schema' => ['$ref' => '#/components/schemas/Problem']]]]],
				'securitySchemes' => ['oauth2' => ['type' => 'oauth2', 'flows' => [
					'authorizationCode' => [
						'authorizationUrl' => $baseUrl . '/oauth/authorize',
						'tokenUrl' => $baseUrl . '/oauth/token',
						'refreshUrl' => $baseUrl . '/oauth/token',
						'scopes' => array_combine(\App\Application\OAuth\OAuthAdministration::Scopes, \App\Application\OAuth\OAuthAdministration::Scopes),
					],
					'clientCredentials' => [
						'tokenUrl' => $baseUrl . '/oauth/token',
						'scopes' => array_combine(\App\Application\OAuth\OAuthAdministration::Scopes, \App\Application\OAuth\OAuthAdministration::Scopes),
					],
				]]],
			],
		];
	}


	/** @return array<string, mixed> */
	private function response(Operation $op): array
	{
		if ($op->status === 204) {
			return ['description' => 'Hotovo'];
		}
		if ($op->name === 'get_invoice_pdf') {
			return ['description' => 'PDF', 'content' => ['application/pdf' => ['schema' => ['type' => 'string', 'format' => 'binary']]]];
		}
		$schema = match (true) {
			$op->output !== null => $this->ref($op->output),
			$op->outputList !== null && $op->input !== null && isset($op->input->getFields()['page']) => ['type' => 'object', 'properties' => [
				'items' => ['type' => 'array', 'items' => $this->ref($op->outputList)],
				'total' => ['type' => 'integer'], 'page' => ['type' => 'integer'], 'limit' => ['type' => 'integer'],
			]],
			$op->outputList !== null => ['type' => 'array', 'items' => $this->ref($op->outputList)],
			default => ['type' => 'object'],
		};
		return ['description' => 'OK', 'content' => ['application/json' => ['schema' => $schema]]];
	}


	/** @return array<string, string> */
	private function ref(string $class): array
	{
		$name = substr((string) strrchr('\\' . $class, '\\'), 1);
		if (!isset($this->schemas[$name])) {
			$this->schemas[$name] = [];
			$this->schemas[$name] = $this->dtoSchema($class);
		}
		return ['$ref' => '#/components/schemas/' . $name];
	}


	/** @return array<string, mixed> */
	private function dtoSchema(string $class): array
	{
		if (!class_exists($class)) {
			return ['type' => 'object'];
		}
		$properties = [];
		$required = [];
		foreach ((new \ReflectionClass($class))->getProperties(\ReflectionProperty::IS_PUBLIC) as $prop) {
			$type = $prop->getType();
			if (!$type instanceof \ReflectionNamedType) {
				continue;
			}
			$listOf = $prop->getAttributes(ListOf::class)[0] ?? null;
			$schema = match (true) {
				$type->getName() === 'int' => ['type' => 'integer'],
				$type->getName() === 'bool' => ['type' => 'boolean'],
				$type->getName() === 'string' => ['type' => 'string'],
				$type->getName() === 'array' && $listOf !== null => ['type' => 'array', 'items' => self::isScalar($listOf->newInstance()->type)
					? ['type' => $listOf->newInstance()->type === 'int' ? 'integer' : 'string']
					: $this->ref($listOf->newInstance()->type)],
				$type->getName() === 'array' => ['type' => 'object'],
				is_subclass_of($type->getName(), Dto::class) => $this->ref($type->getName()),
				default => [],
			};
			if ($type->allowsNull() && isset($schema['type'])) {
				$schema['type'] = [$schema['type'], 'null'];
			}
			$properties[$prop->getName()] = $schema;
			$required[] = $prop->getName();
		}
		return ['type' => 'object', 'properties' => $properties, 'required' => $required];
	}


	private static function isScalar(string $type): bool
	{
		return in_array($type, ['string', 'int'], true);
	}
}
