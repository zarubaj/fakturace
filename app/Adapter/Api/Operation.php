<?php

declare(strict_types=1);

namespace App\Adapter\Api;

use App\Application\Schema\ObjectShape;
use App\Application\Shared\TenantContext;


/**
 * Jedna operace nad aplikační službou: REST endpoint (method + path), MCP tool (name), OpenAPI a JSON Schema
 * z jedné definice. Handler jen předá vstup službě – žádná logika navíc.
 */
final readonly class Operation
{
	/**
	 * @param list<string> $pathParams parametry cesty: celá čísla (companyId, id…), nebo řetězcový výčet podle $enumParams
	 * @param \Closure(TenantContext, array<string, int|string>, array<string, mixed>): mixed $handler
	 * @param class-string|null $output DTO výstupu (OpenAPI); s $outputList seznam / stránkovaný seznam
	 * @param array<string, list<string>> $enumParams řetězcové parametry cesty a jejich povolené hodnoty (např. type šablony)
	 */
	public function __construct(
		public string $name,
		public string $method,
		public string $path,
		public array $pathParams,
		public ?ObjectShape $input,
		public \Closure $handler,
		public ?string $output = null,
		public ?string $outputList = null,
		public int $status = 200,
		public bool $readOnly = false,
		public bool $destructive = false,
		public bool $idempotencyKey = false,
		public bool $mcp = true,
		public array $enumParams = [],
	) {
	}


	/** @return array<string, mixed> JSON Schema jednoho parametru cesty */
	public function paramSchema(string $param): array
	{
		return isset($this->enumParams[$param]) ? ['type' => 'string', 'enum' => $this->enumParams[$param]] : ['type' => 'integer', 'minimum' => 1];
	}


	/**
	 * Hodnoty parametrů cesty z řetězců (REST) nebo argumentů (MCP) na typ parametru.
	 * @param array<string, mixed> $values
	 * @return array<string, int|string>
	 */
	public function castParams(array $values): array
	{
		$out = [];
		foreach ($this->pathParams as $param) {
			$value = $values[$param] ?? null;
			$out[$param] = isset($this->enumParams[$param]) ? (is_scalar($value) ? (string) $value : '') : (int) (is_scalar($value) ? $value : 0);
		}
		return $out;
	}


	/** @return array<string, mixed> JSON Schema argumentů MCP toolu: parametry cesty + vstup */
	public function argumentsSchema(): array
	{
		$schema = $this->input?->toJsonSchema() ?? ['type' => 'object', 'properties' => []];
		$properties = [];
		foreach ($this->pathParams as $param) {
			$properties[$param] = $this->paramSchema($param);
		}
		$schema['properties'] = $properties + (array) ($schema['properties'] ?? []);
		$schema['required'] = array_values(array_unique([...$this->pathParams, ...(array) ($schema['required'] ?? [])]));
		$schema['additionalProperties'] = false;
		return $schema;
	}


	/** @return array<string, string>|null hodnoty parametrů cesty, null = cesta neodpovídá */
	public function match(string $method, string $path): ?array
	{
		if ($method !== $this->method) {
			return null;
		}
		$pattern = '~^' . preg_replace_callback(
			'~\\\{(\w+)\\\}~',
			fn(array $m): string => isset($this->enumParams[$m[1]]) ? '(?<' . $m[1] . '>[a-z_]+)' : '(?<' . $m[1] . '>\d+)',
			preg_quote($this->path, '~'),
		) . '$~D';
		if (!preg_match($pattern, $path, $m)) {
			return null;
		}
		return array_filter($m, is_string(...), ARRAY_FILTER_USE_KEY);
	}
}
