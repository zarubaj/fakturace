<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Shared\Dto;
use App\Model\Account\Passkey;


final readonly class PasskeyDto extends Dto
{
	public function __construct(
		public int $id,
		public string $name,
		public string $createdAt,
		public ?string $lastUsedAt,
	) {
	}


	public static function from(Passkey $passkey): self
	{
		return new self(
			$passkey->getId(),
			$passkey->getName(),
			$passkey->getCreatedAt()->format(\DATE_ATOM),
			$passkey->getLastUsedAt()?->format(\DATE_ATOM),
		);
	}
}
