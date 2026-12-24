<?php

declare(strict_types=1);

namespace App\Application\Tax;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Shared\DomainError;
use App\Model\Tax\TaxYearRepository;
use Brick\Money\Money;


/** Přepočet uzavřeného roku (fyzická osoba) podle aktuálních parametrů a dat – nový snapshot, předchozí zůstává v historii. */
final class RecalculateClosedYearHandler
{
	public function __construct(
		private readonly TaxYearService $service,
		private readonly TaxYearRepository $taxYears,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	public function handle(TenantContext $ctx, int $year): TaxOverviewDto
	{
		$ctx->requireScope('tax:write');
		$this->service->assertYear($year);
		$this->service->assertIndividual($this->service->company($ctx));
		if (!$this->service->isClosed($year)) {
			throw new DomainError('tax.recalculate.not_closed', ['year' => $year]);
		}
		$this->transaction->run(function () use ($ctx, $year): void {
			$company = $this->service->company($ctx);
			$profile = $this->taxYears->findProfile($company->getId(), $year) ?? throw new DomainError('tax.recalculate.no_profile', ['year' => $year]);
			$previous = $this->taxYears->latestSnapshot($profile);
			[$input, $result] = $this->service->calculateClosed($profile);
			$snapshot = $this->service->createSnapshot($ctx, $profile, $input, $result);
			$this->transaction->flush();
			$old = Money::of((string) ($previous?->getResult()['netIncome'] ?? '0'), 'CZK');
			$this->audit->record($ctx, 'tax_year.recalculated', 'tax_year_profile', $profile->getId(), [
				'year' => $year,
				'snapshotId' => $snapshot->getId(),
				'previousFingerprint' => $previous?->getRulesFingerprint(),
				'fingerprint' => $result->rulesFingerprint,
				'netIncomeDifference' => (string) $result->netIncome->minus($old)->getAmount(),
			]);
		});
		return $this->service->overview($ctx, $year);
	}
}
