<?php

declare(strict_types=1);

namespace App\Application\Vat;

use App\Application\Schema\InputValidator;
use App\Application\Shared\TenantContext;
use App\Model\Legislation\VatRates;
use App\Model\Shared\Clock;


/** Sazby DPH platné k datu (výchozí dnes) z legislativních parametrů; all = celá historie. */
final class ListVatRatesQuery
{
	public function __construct(
		private readonly VatRates $rates,
		private readonly Clock $clock,
	) {
	}


	/**
	 * @param array<mixed> $input date, all
	 * @return list<VatRateDto>
	 */
	public function handle(TenantContext $ctx, array $input = []): array
	{
		$ctx->requireAnyScope('tax:read', 'invoices:read', 'expenses:read');
		$v = InputValidator::validate(VatInputs::rates(), $input);
		if ((bool) ($v['all'] ?? false)) {
			return array_map(VatRateDto::from(...), $this->rates->all());
		}
		return array_map(VatRateDto::from(...), $this->rates->at(VatRegistrationMapper::date($v['date'] ?? null, 'date') ?? $this->clock->today()));
	}


	/** @return array<string, string> volby selectu sazby: platné k datu, pak historické s koncem platnosti */
	public function options(\DateTimeImmutable $day, string $noneLabel, string $untilLabel): array
	{
		$options = [];
		foreach ($this->rates->at($day) as $rate) {
			$options[$rate->rate] = $rate->rate . ' %';
		}
		foreach ($this->rates->all() as $rate) {
			$options[$rate->rate] ??= $rate->rate . ' % ' . str_replace('%date%', (string) $rate->validTo?->format('j. n. Y'), $untilLabel);
		}
		return $options + ['none' => $noneLabel];
	}
}
