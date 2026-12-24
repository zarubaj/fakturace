<?php

declare(strict_types=1);

namespace App\Application\Invoice;

use App\Application\Shared\Dto;
use App\Model\Shared\PartySnapshot;


final readonly class PartyDto extends Dto
{
	public function __construct(
		public string $name,
		public ?string $ico,
		public ?string $dic,
		public string $street,
		public string $city,
		public string $zip,
		public string $country,
		public ?string $email,
	) {
	}


	public static function from(PartySnapshot $p): self
	{
		return new self($p->name, $p->ico, $p->dic, $p->street, $p->city, $p->zip, $p->country, $p->email);
	}
}
