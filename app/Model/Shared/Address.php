<?php

declare(strict_types=1);

namespace App\Model\Shared;

use Doctrine\ORM\Mapping as ORM;


#[ORM\Embeddable]
final class Address
{
	public function __construct(
		#[ORM\Column(type: 'string', length: 255)]
		public readonly string $street = '',
		#[ORM\Column(type: 'string', length: 255)]
		public readonly string $city = '',
		#[ORM\Column(type: 'string', length: 20)]
		public readonly string $zip = '',
		#[ORM\Column(type: 'string', length: 2, options: ['fixed' => true])]
		public readonly string $country = 'CZ',
	) {
	}
}
