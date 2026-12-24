<?php

declare(strict_types=1);

namespace App\Model\Shared;

use Doctrine\ORM\Mapping as ORM;


/**
 * Snapshot strany dokladu (dodavatel / odběratel) v okamžiku vystavení – na dokladu dvakrát
 * s prefixy supplier_ a customer_. PDF i API čtou výhradně snapshot.
 */
#[ORM\Embeddable]
final class PartySnapshot
{
	public function __construct(
		#[ORM\Column(type: 'string', length: 255)]
		public readonly string $name = '',
		#[ORM\Column(type: 'string', length: 8, nullable: true)]
		public readonly ?string $ico = null,
		#[ORM\Column(type: 'string', length: 14, nullable: true)]
		public readonly ?string $dic = null,
		#[ORM\Column(type: 'string', length: 255)]
		public readonly string $street = '',
		#[ORM\Column(type: 'string', length: 255)]
		public readonly string $city = '',
		#[ORM\Column(type: 'string', length: 20)]
		public readonly string $zip = '',
		#[ORM\Column(type: 'string', length: 2, options: ['fixed' => true])]
		public readonly string $country = 'CZ',
		#[ORM\Column(type: 'string', length: 255, nullable: true)]
		public readonly ?string $email = null,
	) {
	}


	public function isEmpty(): bool
	{
		return trim($this->name) === '';
	}


	/** @return array<string, string|null> */
	public function toArray(): array
	{
		return [
			'name' => $this->name,
			'ico' => $this->ico,
			'dic' => $this->dic,
			'street' => $this->street,
			'city' => $this->city,
			'zip' => $this->zip,
			'country' => $this->country,
			'email' => $this->email,
		];
	}
}
