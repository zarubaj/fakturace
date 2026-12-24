<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth\Entity;

use Doctrine\ORM\Mapping as ORM;


/** Číselník scopes (naplněný migrací); popisy pro souhlasovou obrazovku jsou v translátoru. */
#[ORM\Entity]
#[ORM\Table(name: 'oauth_scope')]
class OAuthScope
{
	public const array All = [
		'contacts:read', 'contacts:write', 'invoices:read', 'invoices:write', 'payments:write', 'settings:read', 'settings:write', 'tax:read', 'tax:write', 'bank:read', 'bank:write', 'expenses:read', 'expenses:write',
	];

	#[ORM\Id]
	#[ORM\Column(type: 'string', length: 50)]
	private string $identifier;


	public function __construct(string $identifier)
	{
		$this->identifier = $identifier;
	}


	public function getIdentifier(): string
	{
		return $this->identifier;
	}
}
