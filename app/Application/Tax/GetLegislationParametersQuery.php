<?php

declare(strict_types=1);

namespace App\Application\Tax;

use App\Application\Schema\InputValidator;
use App\Application\Shared\TenantContext;
use App\Model\Company\LegalForm;
use App\Model\Legislation\LegalValue;
use App\Model\Legislation\LegislationRepository;
use App\Model\Legislation\LegislationSnapshot;
use App\Model\Legislation\MissingLegislation;
use App\Model\Tax\TaxCalculationRules;


/** Přehled legislativních parametrů a strategií roku pro právní formu („Parametry roku“) se zdroji. */
final class GetLegislationParametersQuery
{
	public function __construct(
		private readonly LegislationRepository $legislation,
		private readonly TaxCalculationRules $rules,
	) {
	}


	/** @param array<mixed> $input TaxInputs::legislation() */
	public function handle(TenantContext $ctx, int $year, array $input): LegislationParametersDto
	{
		$ctx->requireScope('tax:read');
		$form = LegalForm::from((string) InputValidator::validate(TaxInputs::legislation(), $input)['legalForm']);
		$values = [];
		$missing = [];
		$end = new \DateTimeImmutable(sprintf('%04d-12-31', $year));
		foreach (LegislationSnapshot::annualKeys($form) as $key) {
			try {
				$values[] = $this->legislation->get($key, $end, $form);
			} catch (MissingLegislation) {
				$missing[] = $key;
			}
		}
		foreach (LegislationSnapshot::monthlyKeys($form) as $key) {
			$found = [];
			for ($month = 1; $month <= 12; $month++) {
				try {
					$value = $this->legislation->get($key, new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)), $form);
					$found[$value->identity()] = $value;
				} catch (MissingLegislation) {
					$missing[] = $key;
				}
			}
			array_push($values, ...array_values($found));
		}
		$strategies = $this->rules->names($year, $form);
		if ($form === LegalForm::Individual && count($strategies) < 3) {
			$missing[] = 'rules';
		}
		return new LegislationParametersDto($year, $form->value, array_map(static fn(LegalValue $v): LegalParameterDto => LegalParameterDto::from($v), $values),
			array_values(array_unique($missing)), $strategies);
	}
}
