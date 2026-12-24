<?php

declare(strict_types=1);

namespace App\Infrastructure\Registry;

use App\Application\Registry\RegistrySubjectDto;
use Nette\Localization\Translator;


/**
 * Odpověď ARES (REST API ekonomicke-subjekty-v-be, schéma EkonomickySubjekt) → pole firmy / kontaktu.
 * Adresa ze strukturovaného sídla (ulice nebo část obce + číslo popisné/orientační), PSČ „140 00“,
 * u subjektů ve veřejném rejstříku text zápisu ze spisové značky (např. „B 8525/MSPH“).
 */
final class AresSubjectMapper
{
	/** rejstříkové soudy podle zkratky ve spisové značce */
	private const array Courts = ['MSPH', 'KSPH', 'KSCB', 'KSPL', 'KSUL', 'KSHK', 'KSBR', 'KSOS'];


	public function __construct(
		private readonly Translator $translator,
	) {
	}


	/** @param array<mixed> $data */
	public function map(array $data): RegistrySubjectDto
	{
		$seat = is_array($data['sidlo'] ?? null) ? $data['sidlo'] : [];
		$legalForm = (string) ($data['pravniForma'] ?? '');
		$registrations = is_array($data['seznamRegistraci'] ?? null) ? $data['seznamRegistraci'] : [];
		return new RegistrySubjectDto(
			ico: (string) ($data['ico'] ?? ''),
			name: self::clean((string) ($data['obchodniJmeno'] ?? '')),
			// číselník právních forem ČSÚ: 1xx fyzické osoby (101 podnikatel dle živnostenského zákona…)
			legalForm: str_starts_with($legalForm, '1') && strlen($legalForm) === 3 && $legalForm < '111' ? 'individual' : 'legal_entity',
			dic: self::stringOrNull($data['dic'] ?? null),
			street: $this->street($seat),
			city: $this->city($seat),
			zip: self::zip($seat['psc'] ?? null),
			country: self::stringOrNull($seat['kodStatu'] ?? null) ?? 'CZ',
			registryText: $this->registryText($data),
			vatRegistered: ($registrations['stavZdrojeDph'] ?? null) === 'AKTIVNI',
			active: ($data['datumZaniku'] ?? null) === null,
		);
	}


	/** @param array<mixed> $seat */
	private function street(array $seat): ?string
	{
		$number = self::stringOrNull($seat['cisloDomovni'] ?? null);
		$orientation = self::stringOrNull($seat['cisloOrientacni'] ?? null);
		if ($orientation !== null) {
			$orientation .= (string) ($seat['cisloOrientacniPismeno'] ?? '');
		}
		// typ 2 = číslo evidenční
		if ($number !== null && (int) ($seat['typCisloDomovni'] ?? 1) === 2) {
			$number = 'č. ev. ' . $number;
		}
		$numbers = implode('/', array_filter([$number, $orientation], static fn(?string $v): bool => $v !== null));
		$street = self::stringOrNull($seat['nazevUlice'] ?? null);
		if ($street === null && $numbers !== '') {
			// obec bez ulic: část obce + číslo popisné
			$street = self::stringOrNull($seat['nazevCastiObce'] ?? null) ?? self::stringOrNull($seat['nazevObce'] ?? null);
		}
		if ($street === null) {
			// zahraniční nebo nestrukturovaná adresa
			return self::stringOrNull($seat['textovaAdresa'] ?? null);
		}
		return trim($street . ' ' . $numbers);
	}


	/** @param array<mixed> $seat */
	private function city(array $seat): ?string
	{
		$city = self::stringOrNull($seat['nazevObce'] ?? null);
		// Praha: městský obvod (Praha 4), jak ho uvádí textová adresa
		$district = self::stringOrNull($seat['nazevMestskehoObvodu'] ?? null);
		if ($city === 'Praha' && $district !== null && str_starts_with($district, 'Praha')) {
			return $district;
		}
		return $city;
	}


	private static function zip(mixed $psc): ?string
	{
		$psc = self::stringOrNull($psc);
		if ($psc === null) {
			return null;
		}
		$psc = str_pad($psc, 5, '0', STR_PAD_LEFT);
		return preg_match('~^\d{5}$~D', $psc) ? substr($psc, 0, 3) . ' ' . substr($psc, 3) : $psc;
	}


	/** @param array<mixed> $data */
	private function registryText(array $data): ?string
	{
		foreach (is_array($data['dalsiUdaje'] ?? null) ? $data['dalsiUdaje'] : [] as $record) {
			$fileNumber = is_array($record) ? self::stringOrNull($record['spisovaZnacka'] ?? null) : null;
			if ($fileNumber === null || !preg_match('~^([A-Za-z]+)\s+(\d+)\s*/\s*([A-Z]+)$~D', $fileNumber, $m)) {
				continue;
			}
			if (!in_array($m[3], self::Courts, true)) {
				return (string) $this->translator->translate('ui.ares.registry_text_raw', ['fileNumber' => $fileNumber]);
			}
			return (string) $this->translator->translate('ui.ares.registry_text', [
				'court' => $this->translator->translate('ui.ares.court.' . $m[3]),
				'section' => $m[1],
				'insert' => $m[2],
			]);
		}
		return null;
	}


	private static function stringOrNull(mixed $value): ?string
	{
		if (!is_scalar($value)) {
			return null;
		}
		$value = trim((string) $value);
		return $value === '' ? null : $value;
	}


	/** ARES občas vrací vícenásobné mezery v názvu */
	private static function clean(string $value): string
	{
		return trim((string) preg_replace('~\s+~u', ' ', $value));
	}
}
