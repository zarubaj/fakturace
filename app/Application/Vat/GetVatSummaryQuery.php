<?php

declare(strict_types=1);

namespace App\Application\Vat;

use App\Application\Schema\InputValidator;
use App\Application\Shared\TenantContext;
use App\Application\Shared\ValidationFailed;
use App\Model\Company\CompanyRepository;
use App\Model\Legislation\VatRates;
use App\Model\Shared\Clock;
use Brick\Math\BigDecimal;


/**
 * Přehled DPH za zdaňovací období: výstup po sazbách, plnění bez daně podle režimů,
 * samovyměření, odpočet, výsledek, podklad souhrnného a kontrolního hlášení. Jen podklad – žádný export ani podání.
 * Výchozí období = to, ve kterém je dnešek, podle zdaňovacího období registrace (měsíc / čtvrtletí).
 */
final class GetVatSummaryQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly VatSummarySource $source,
		private readonly VatRates $rates,
		private readonly Clock $clock,
	) {
	}


	/** @param array<mixed> $input period (YYYY-MM | YYYY-Qn) */
	public function handle(TenantContext $ctx, array $input = []): VatSummaryReportDto
	{
		$ctx->requireScope('tax:read');
		$v = InputValidator::validate(VatInputs::summary(), $input);
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$today = $this->clock->today();
		$period = isset($v['period']) ? (string) $v['period'] : self::periodOf($today, $company->vatRegistrationAt($today)?->getTaxPeriod()->value ?? 'month');
		[$from, $to, $months] = self::range($period);
		$registration = $company->vatRegistrationAt($to);
		$threshold = $this->rates->parameter('vat.kh_item_threshold', $to);

		$outputs = array_map(static fn(array $r) => new VatLineDto(self::rate($r['rate']), self::amount($r['base']), self::amount($r['vat'])),
			$this->source->outputsByRate($company->getId(), $from->format('Y-m-d'), $to->format('Y-m-d')));
		$modes = $this->source->outputsByMode($company->getId(), $from->format('Y-m-d'), $to->format('Y-m-d'));
		$received = $this->source->receivedVatLines($company->getId(), $months);

		// samovyměření a odpočet po sazbách
		$selfAssessed = [];
		$deductions = [];
		$b2 = [];
		$b3 = [];
		foreach ($received as $line) {
			$rate = self::rate($line['rate']);
			if ($line['reverseCharge']) {
				$selfAssessed[$rate] = self::add($selfAssessed[$rate] ?? null, $rate, $line['base'], $line['vat']);
			}
			if (BigDecimal::of($line['deductible'])->isZero()) {
				continue;
			}
			$deductions[$rate] = self::add($deductions[$rate] ?? null, $rate, $line['base'], $line['deductible']);
			if ($line['reverseCharge']) {
				continue; // samovyměření jde do oddílu A.2 / B.1, ne B.2 / B.3
			}
			if ($line['dic'] !== null && BigDecimal::of($line['total'])->abs()->isGreaterThan($threshold)) {
				$b2[$line['id']] = self::doc($b2[$line['id']] ?? null, $line['id'], $line['supplierNumber'] ?? $line['number'], $line['dic'], $line['date'], $line['base'], $line['deductible'], $line['total']);
			} else {
				$b3[$rate] = self::add($b3[$rate] ?? null, $rate, $line['base'], $line['deductible']);
			}
		}

		// kontrolní hlášení – vydané
		$a4 = [];
		$a5 = [];
		foreach ($this->source->issuedVatDocuments($company->getId(), $from->format('Y-m-d'), $to->format('Y-m-d')) as $line) {
			$rate = self::rate($line['rate']);
			if ($line['dic'] !== null && $line['dic'] !== '' && BigDecimal::of($line['total'])->abs()->isGreaterThan($threshold)) {
				$a4[$line['id']] = self::doc($a4[$line['id']] ?? null, $line['id'], $line['number'], $line['dic'], $line['date'], $line['base'], $line['vat'], $line['total']);
			} else {
				$a5[$rate] = self::add($a5[$rate] ?? null, $rate, $line['base'], $line['vat']);
			}
		}

		$outputVat = BigDecimal::zero();
		foreach ([...$outputs, ...array_values($selfAssessed)] as $line) {
			$outputVat = $outputVat->plus($line->vat);
		}
		$deductionVat = BigDecimal::zero();
		foreach ($deductions as $line) {
			$deductionVat = $deductionVat->plus($line->vat);
		}
		return new VatSummaryReportDto(
			period: $period,
			from: $from->format('Y-m-d'),
			to: $to->format('Y-m-d'),
			status: $company->vatStatusAt($to)->value,
			taxPeriod: $registration?->getTaxPeriod()?->value,
			outputs: $outputs,
			reverseChargeDomestic: self::amount($modes['reverse_charge'] ?? '0'),
			euServices: self::amount($modes['eu_reverse_charge'] ?? '0'),
			outsideScope: self::amount($modes['outside_scope'] ?? '0'),
			exempt: self::amount($modes['exempt'] ?? '0'),
			selfAssessed: array_values($selfAssessed),
			deductions: array_values($deductions),
			outputVat: self::amount((string) $outputVat),
			deductionVat: self::amount((string) $deductionVat),
			result: self::amount((string) $outputVat->minus($deductionVat)),
			euSales: array_map(static fn(array $r) => new EuSalesLineDto($r['dic'], $r['name'], '3', self::amount($r['value'])),
				$this->source->euServices($company->getId(), $from->format('Y-m-d'), $to->format('Y-m-d'))),
			khA4: array_values($a4),
			khA5: array_values($a5),
			khB2: array_values($b2),
			khB3: array_values($b3),
			khThreshold: self::amount((string) $threshold),
		);
	}


	/** období obsahující den: „2026-03“, nebo čtvrtletí „2026-Q1“ */
	public static function periodOf(\DateTimeImmutable $day, string $taxPeriod): string
	{
		return $taxPeriod === 'quarter'
			? $day->format('Y') . '-Q' . intdiv((int) $day->format('n') - 1, 3) + 1
			: $day->format('Y-m');
	}


	/**
	 * @return array{\DateTimeImmutable, \DateTimeImmutable, list<string>} od, do, měsíce YYYY-MM
	 * @throws ValidationFailed
	 */
	public static function range(string $period): array
	{
		if (preg_match('~^(\d{4})-Q([1-4])$~D', $period, $m)) {
			$first = new \DateTimeImmutable(sprintf('%s-%02d-01', $m[1], ((int) $m[2] - 1) * 3 + 1));
			$months = [$first->format('Y-m'), $first->modify('+1 month')->format('Y-m'), $first->modify('+2 months')->format('Y-m')];
			return [$first, $first->modify('+3 months -1 day'), $months];
		}
		if (preg_match('~^(\d{4})-(0[1-9]|1[0-2])$~D', $period)) {
			$first = new \DateTimeImmutable($period . '-01');
			return [$first, $first->modify('last day of this month'), [$period]];
		}
		throw ValidationFailed::field('period', 'vat.period_invalid');
	}


	private static function rate(string $rate): string
	{
		return VatRates::normalize($rate);
	}


	private static function amount(string $value): string
	{
		return (string) BigDecimal::of($value)->toScale(2);
	}


	private static function add(?VatLineDto $line, string $rate, string $base, string $vat): VatLineDto
	{
		return new VatLineDto($rate,
			self::amount((string) BigDecimal::of($line->base ?? '0')->plus($base)),
			self::amount((string) BigDecimal::of($line->vat ?? '0')->plus($vat)));
	}


	private static function doc(?KhDocumentDto $doc, int $id, string $number, ?string $dic, string $date, string $base, string $vat, string $total): KhDocumentDto
	{
		return new KhDocumentDto($id, $number, $dic, $date,
			self::amount((string) BigDecimal::of($doc->base ?? '0')->plus($base)),
			self::amount((string) BigDecimal::of($doc->vat ?? '0')->plus($vat)),
			self::amount($total));
	}
}
