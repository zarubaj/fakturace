<?php

declare(strict_types=1);

namespace App\Infrastructure\Registry;

use App\Application\Registry\VatSubjectDto;
use App\Model\Shared\DomainError;


/** Odpověď SOAP operace getStatusNespolehlivySubjektRozsirenyV2 → VatSubjectDto (první subjekt). */
final class VatSubjectXmlMapper
{
	private const array Types = [
		'PLATCE_DPH' => 'payer',
		'IDENTIFIKOVANA_OSOBA' => 'identified',
		'SKUPINA_DPH' => 'group',
		'NESPOLEHLIVA_OSOBA' => 'unreliable_person',
		'NENALEZEN' => 'not_found',
	];


	/** @throws DomainError vat_registry.unavailable – chybná odpověď, odstávka (statusCode ≠ 0) */
	public function map(string $xml, string $dic): VatSubjectDto
	{
		$previous = libxml_use_internal_errors(true);
		try {
			$doc = simplexml_load_string($xml, options: LIBXML_NONET);
		} finally {
			libxml_use_internal_errors($previous);
		}
		if ($doc === false) {
			throw new DomainError('vat_registry.unavailable');
		}
		$status = $doc->xpath('//*[local-name()="status"]')[0] ?? null;
		if ($status === null || (string) $status['statusCode'] !== '0') {
			throw new DomainError('vat_registry.unavailable');
		}
		$subject = $doc->xpath('//*[local-name()="statusSubjektu" or local-name()="statusPlatceDPH"]')[0] ?? null;
		$digits = substr($dic, 2);
		if ($subject === null || (string) $subject['dic'] !== $digits) {
			return new VatSubjectDto($dic, 'not_found', false, null, null, null, []);
		}
		$type = self::Types[(string) $subject['typSubjektu']] ?? ((string) $subject['nespolehlivyPlatce'] === 'NENALEZEN' ? 'not_found' : 'payer');
		$accounts = [];
		foreach ($subject->xpath('.//*[local-name()="ucet"]') ?: [] as $account) {
			if ((string) $account['datumZverejneniUkonceni'] !== '') {
				continue; // zveřejnění účtu skončilo
			}
			$standard = $account->xpath('./*[local-name()="standardniUcet"]')[0] ?? null;
			$other = $account->xpath('./*[local-name()="nestandardniUcet"]')[0] ?? null;
			if ($standard !== null) {
				$prefix = (string) $standard['predcisli'];
				$accounts[] = ($prefix !== '' ? $prefix . '-' : '') . $standard['cislo'] . '/' . $standard['kodBanky'];
			} elseif ($other !== null) {
				$accounts[] = (string) $other['cislo'];
			}
		}
		$name = $subject->xpath('./*[local-name()="nazevSubjektu"]')[0] ?? null;
		$since = (string) $subject['datumZverejneniNespolehlivosti'];
		$office = (string) $subject['cisloFu'];
		return new VatSubjectDto(
			$dic,
			$type,
			(string) $subject['nespolehlivyPlatce'] === 'ANO',
			$since !== '' ? $since : null,
			$office !== '' ? $office : null,
			$name !== null ? (preg_replace('~\s+~u', ' ', trim((string) $name)) ?? '') : null,
			$accounts,
		);
	}
}
