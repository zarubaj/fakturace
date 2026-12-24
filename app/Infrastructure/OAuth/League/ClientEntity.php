<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth\League;

use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\Traits\ClientTrait;
use League\OAuth2\Server\Entities\Traits\EntityTrait;


final class ClientEntity implements ClientEntityInterface
{
	use EntityTrait;
	use ClientTrait;


	/**
	 * @param list<string> $redirectUris
	 * @param list<string> $scopes povolené scopes klienta
	 */
	public function __construct(
		string $identifier,
		string $name,
		array $redirectUris,
		bool $confidential,
		public readonly ?int $accountId,
		public readonly array $scopes,
		public readonly bool $cimd,
	) {
		\assert($identifier !== '');
		$this->setIdentifier($identifier);
		$this->name = $name;
		$this->redirectUri = $redirectUris;
		$this->isConfidential = $confidential;
	}
}
