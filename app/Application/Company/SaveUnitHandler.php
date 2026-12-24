<?php

declare(strict_types=1);

namespace App\Application\Company;

use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Company\CompanyRepository;
use App\Model\Company\Unit;


final class SaveUnitHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @param array<mixed> $input */
	public function handle(TenantContext $ctx, ?int $id, array $input): UnitDto
	{
		$ctx->requireScope('settings:write');
		$v = InputValidator::validate(CompanyInputs::unit(), $input);
		$code = CompanyMapper::str($v['code']);
		return $this->transaction->run(function () use ($ctx, $id, $v, $code): UnitDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			foreach ($this->companies->listUnits($company->getId()) as $other) {
				if ($other->getCode() === $code && $other->getId() !== $id) {
					throw ValidationFailed::field('code', 'unit.code_taken');
				}
			}
			if ($id === null) {
				$unit = new Unit($company, $code, CompanyMapper::str($v['label']), (int) ($v['sortOrder'] ?? 0));
				$this->companies->add($unit);
			} else {
				$unit = $this->companies->getUnit($company->getId(), $id);
			}
			$unit->update($code, CompanyMapper::str($v['label']), (int) ($v['sortOrder'] ?? 0), (bool) ($v['active'] ?? true));
			$this->transaction->flush();
			$this->audit->record($ctx, $id === null ? 'unit.created' : 'unit.updated', 'unit', $unit->getId());
			return UnitDto::from($unit);
		});
	}
}
