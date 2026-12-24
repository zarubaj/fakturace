<?php

declare(strict_types=1);

namespace App\Application\Tax;

use App\Application\Shared\Dto;


/** Uložený výsledek uzavřeného roku; outdated = aktuální parametry nebo data dávají jiný výsledek. */
final readonly class SnapshotInfoDto extends Dto
{
	public function __construct(
		public int $id,
		public string $createdAt,
		public string $rulesFingerprint,
		public bool $outdated,
		/** čistý příjem podle aktuálních parametrů a dat */
		public ?string $currentNetIncome,
		/** aktuální − uložený čistý příjem */
		public ?string $netIncomeDifference,
		/** počet uložených verzí (historie) */
		public int $versions,
	) {
	}
}
