<?php

declare(strict_types=1);

namespace App\Tests\Toolkit;

use App\Application\Registry\BusinessRegistry;
use App\Application\Registry\RegistrySubjectDto;
use App\Infrastructure\Registry\AresSubjectMapper;
use App\Model\Shared\DomainError;
use Nette\Utils\Json;


/**
 * ARES v testech a E2E: odpovědi z tests/Fixtures/ares/<ico>.json (skutečný tvar API), jiné IČO = nenalezeno,
 * IČO 11111119 = rejstřík nedostupný.
 */
final class FixtureBusinessRegistry implements BusinessRegistry
{
	public const string UnavailableIco = '11111119';

	public int $lookups = 0;


	public function __construct(
		private readonly string $dir,
		private readonly AresSubjectMapper $mapper,
	) {
	}


	public function findByIco(string $ico): ?RegistrySubjectDto
	{
		$this->lookups++;
		if ($ico === self::UnavailableIco) {
			throw new DomainError('registry.unavailable');
		}
		$file = $this->dir . "/$ico.json";
		if (!is_file($file)) {
			return null;
		}
		$data = Json::decode((string) file_get_contents($file), forceArrays: true);
		\assert(is_array($data));
		return $this->mapper->map($data);
	}
}
