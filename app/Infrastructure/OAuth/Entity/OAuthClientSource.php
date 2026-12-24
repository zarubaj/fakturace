<?php

declare(strict_types=1);

namespace App\Infrastructure\OAuth\Entity;

use App\Model\Shared\HasTimestamps;
use App\Model\Shared\Timestamps;
use Doctrine\ORM\Mapping as ORM;


/** Allowlist zdrojů CIMD klientů per účet: vzor hostu (`claude.ai`, `*.anthropic.com`). Výchozí prázdný. */
#[ORM\Entity]
#[ORM\Table(name: 'oauth_client_source')]
#[ORM\UniqueConstraint(columns: ['account_id', 'host_pattern'])]
class OAuthClientSource implements HasTimestamps
{
	use Timestamps;

	#[ORM\Id]
	#[ORM\GeneratedValue]
	#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
	private int $id;


	public function __construct(
		#[ORM\Column(type: 'bigint', options: ['unsigned' => true])]
		private int $accountId,
		#[ORM\Column(type: 'string', length: 255)]
		private string $hostPattern,
		#[ORM\Column(type: 'boolean')]
		private bool $enabled = true,
	) {
	}


	public function getId(): int
	{
		return $this->id;
	}


	public function getAccountId(): int
	{
		return $this->accountId;
	}


	public function getHostPattern(): string
	{
		return $this->hostPattern;
	}


	public function isEnabled(): bool
	{
		return $this->enabled;
	}


	public function setEnabled(bool $enabled): void
	{
		$this->enabled = $enabled;
	}


	/** `*.example.com` odpovídá subdoménám (ne samotné example.com), jinak přesná shoda; bez rozlišení velikosti */
	public function matches(string $host): bool
	{
		$host = strtolower($host);
		$pattern = strtolower($this->hostPattern);
		if (str_starts_with($pattern, '*.')) {
			return str_ends_with($host, substr($pattern, 1)) && strlen($host) > strlen($pattern) - 1;
		}
		return $host === $pattern;
	}
}
