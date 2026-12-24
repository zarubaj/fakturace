<?php

declare(strict_types=1);

namespace App\Application\Tax;

use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Account\AccountRepository;
use App\Model\Legislation\MissingLegislation;
use App\Model\Tax\TaxYearProfile;
use App\Model\Tax\TaxYearRepository;


/**
 * Uloží daňový profil roku (jen fyzická osoba – OSVČ). U uzavřeného roku jde o opravu: vznikne nový snapshot,
 * starý zůstane v historii.
 */
final class SaveTaxYearProfileHandler
{
	public function __construct(
		private readonly TaxYearService $service,
		private readonly TaxYearRepository $taxYears,
		private readonly AccountRepository $accounts,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @param array<mixed> $input TaxInputs::profile() */
	public function handle(TenantContext $ctx, int $year, array $input): TaxOverviewDto
	{
		$ctx->requireScope('tax:write');
		$this->service->assertYear($year);
		$this->service->assertIndividual($this->service->company($ctx));
		$data = TaxProfileMapper::data(InputValidator::validate(TaxInputs::profile(), $input));
		$this->transaction->run(function () use ($ctx, $year, $data): void {
			$company = $this->service->company($ctx);
			$user = $ctx->userId !== null ? $this->accounts->getUser($ctx->userId) : null;
			$profile = $this->taxYears->findProfile($company->getId(), $year);
			$created = $profile === null;
			if ($profile === null) {
				$profile = new TaxYearProfile($company, $year, $data, $user);
				$this->taxYears->add($profile);
			} else {
				$profile->update($data, $user);
			}
			$this->transaction->flush();
			$snapshotId = null;
			if ($this->service->isClosed($year)) {
				try {
					[$in, $result] = $this->service->calculateClosed($profile);
					$snapshot = $this->service->createSnapshot($ctx, $profile, $in, $result);
					$this->transaction->flush();
					$snapshotId = $snapshot->getId();
				} catch (MissingLegislation) {
					// bez parametrů roku se snapshot nevytvoří; přehled ukáže chybějící parametr
				}
			}
			$this->audit->record($ctx, 'tax_profile.saved', 'tax_year_profile', $profile->getId(), array_filter([
				'year' => $year, 'created' => $created, 'snapshotId' => $snapshotId,
			], static fn($v) => $v !== null));
		});
		return $this->service->overview($ctx, $year);
	}
}
