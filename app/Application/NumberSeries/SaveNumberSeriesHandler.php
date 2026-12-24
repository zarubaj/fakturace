<?php

declare(strict_types=1);

namespace App\Application\NumberSeries;

use App\Application\Company\CompanyMapper;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentDirection;
use App\Model\Document\DocumentType;
use App\Model\NumberSeries\InvalidNumberFormat;
use App\Model\NumberSeries\NumberFormat;
use App\Model\NumberSeries\NumberSeries;
use App\Model\NumberSeries\NumberSeriesCounterStore;
use App\Model\NumberSeries\NumberSeriesRepository;
use App\Model\NumberSeries\ResetPeriod;


/**
 * Založení / úprava číselné řady. Validace formátu (NumberFormat), unikátní kód v rámci typu, žádná kolize
 * vzoru s jinou aktivní řadou téhož typu; řadě s přidělenými čísly nelze změnit formát ani periodu.
 */
final class SaveNumberSeriesHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly NumberSeriesRepository $series,
		private readonly NumberSeriesCounterStore $store,
		private readonly NumberSeriesReader $reader,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @param array<mixed> $input */
	public function handle(TenantContext $ctx, ?int $id, array $input): NumberSeriesDto
	{
		$ctx->requireScope('settings:write');
		$v = InputValidator::validate(NumberSeriesInputs::series(), $input);
		$type = DocumentType::from(CompanyMapper::str($v['documentType'] ?? 'invoice'));
		$direction = DocumentDirection::from(CompanyMapper::str($v['direction'] ?? 'issued'));
		$code = CompanyMapper::str($v['code']);
		$format = CompanyMapper::str($v['format']);
		$period = ResetPeriod::from(CompanyMapper::str($v['resetPeriod'] ?? 'year'));
		$active = (bool) ($v['active'] ?? true);
		try {
			$numberFormat = new NumberFormat($format);
			$numberFormat->assertSupports($period);
		} catch (InvalidNumberFormat $e) {
			throw ValidationFailed::field('format', $e->errorCode, $e->params);
		}

		return $this->transaction->run(function () use ($ctx, $id, $v, $type, $direction, $code, $format, $period, $active, $numberFormat): NumberSeriesDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$series = $id === null ? null : $this->series->get($company->getId(), $id);
			if ($series !== null && $series->getDocumentType() !== $type) {
				throw ValidationFailed::field('documentType', 'number_series.type_immutable');
			}
			if ($series !== null) {
				$direction = $series->getDirection(); // směr se po založení nemění
			}
			// kód i formát napříč všemi typy: čísla a VS výzvy k úhradě se nesmí plést s fakturami (párování podle VS)
			foreach ($this->series->list($company->getId()) as $other) {
				if ($other === $series) {
					continue;
				}
				if ($other->getCode() === $code) {
					throw ValidationFailed::field('code', 'number_series.code_taken');
				}
				if ($active && $other->isActive() && $other->numberFormat()->collidesWith($numberFormat)) {
					throw ValidationFailed::field('format', 'number_series.format.collision', ['series' => $other->getCode()]);
				}
			}

			if ($series === null) {
				$series = new NumberSeries($company, $type, $code, CompanyMapper::str($v['name']), $format, $period, $direction);
				$this->series->add($series);
			} else {
				$formatChanged = $series->getFormat() !== $format || $series->getResetPeriod() !== $period;
				if ($formatChanged && $this->store->hasAllocatedNumbers($series->getId())) {
					throw ValidationFailed::field('format', 'number_series.format.locked');
				}
				$series->changeFormat($format, $period);
				$series->rename($code, CompanyMapper::str($v['name']));
			}
			$series->setActive($active);
			$isDefault = (bool) ($v['isDefault'] ?? false) && $active;
			$series->setDefault($isDefault);
			if ($isDefault) {
				foreach ($this->series->list($company->getId(), $type) as $other) {
					if ($other !== $series && $other->getDirection() === $series->getDirection()) {
						$other->setDefault(false);
					}
				}
			}
			$this->transaction->flush();
			$this->audit->record($ctx, $id === null ? 'number_series.created' : 'number_series.updated', 'number_series', $series->getId(), [
				'format' => $format,
				'resetPeriod' => $period->value,
			]);
			return $this->reader->dto($series);
		});
	}
}
