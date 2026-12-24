<?php

declare(strict_types=1);

namespace App\Application\Vat;

use App\Application\Registry\VatPayerRegistry;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Account\AccountRepository;
use App\Model\Company\Company;
use App\Model\Company\CompanyRepository;
use App\Model\Company\VatRegistration;
use App\Model\Company\VatStatus;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;
use App\Model\Shared\NotFound;


/**
 * Založení (id = null) nebo úprava intervalu registrace k DPH.
 * Trvající dřívější interval se novým ukončí; překryv nebo kolize s vystavenými doklady = chyba a nic se neuloží.
 * DIČ registrace platné dnes se ověří v Registru plátců DPH – jen informace, nikdy blokace.
 */
final class SaveVatRegistrationHandler
{
	/** chyby entity → pole formuláře / API */
	private const array Fields = [
		'vat_registration.dic_invalid' => 'dic',
		'vat_registration.valid_to_before_from' => 'validTo',
		'vat_registration.tax_period_required' => 'taxPeriod',
		'vat_registration.overlap' => 'validFrom',
	];


	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly AccountRepository $accounts,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
		private readonly VatRegistrationGuard $guard,
		private readonly VatPayerRegistry $registry,
		private readonly ListVatRegistrationsQuery $list,
	) {
	}


	/**
	 * @param array<mixed> $input
	 * @throws ValidationFailed
	 */
	public function handle(TenantContext $ctx, ?int $id, array $input): VatRegistrationsDto
	{
		$ctx->requireScope('settings:write');
		$data = VatRegistrationMapper::data(InputValidator::validate(VatInputs::registration(), $input));
		$today = $this->clock->today();
		$saved = $this->transaction->run(function () use ($ctx, $id, $data, $today): VatRegistration {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$this->companies->lock($company);
			try {
				if ($id === null) {
					$user = $ctx->userId === null ? null : $this->accounts->getUser($ctx->userId);
					[$registration, $ended] = $company->addVatRegistration($data, $user, $today);
				} else {
					$ended = [];
					$registration = self::find($company, $id);
					$company->updateVatRegistration($registration, $data, $today);
				}
			} catch (ValidationFailed $e) {
				throw $e;
			} catch (DomainError $e) {
				throw isset(self::Fields[$e->errorCode]) ? ValidationFailed::field(self::Fields[$e->errorCode], $e->errorCode, $e->params) : $e;
			}
			$this->guard->assertNoConflicts($company);
			$this->transaction->flush();
			foreach ($ended as $other) {
				$this->audit->record($ctx, 'vat_registration.ended', 'company', $company->getId(), self::payload($other));
			}
			$this->audit->record($ctx, $id === null ? 'vat_registration.created' : 'vat_registration.updated', 'company', $company->getId(), self::payload($registration));
			return $registration;
		});
		$result = $this->list->handle($ctx);
		return new VatRegistrationsDto($result->current, $result->registrations, $saved->covers($today) ? $this->check($saved) : null);
	}


	/** @throws NotFound registrace neexistuje nebo patří jiné firmě */
	public static function find(Company $company, int $id): VatRegistration
	{
		return $company->getVatRegistration($id);
	}


	/** @return array<string, string|null> */
	public static function payload(VatRegistration $r): array
	{
		return [
			'id' => (string) $r->getId(),
			'status' => $r->getStatus()->value,
			'validFrom' => $r->getValidFrom()->format('Y-m-d'),
			'validTo' => $r->getValidTo()?->format('Y-m-d'),
			'dic' => $r->getDic(),
			'taxPeriod' => $r->getTaxPeriod()?->value,
		];
	}


	private function check(VatRegistration $registration): string
	{
		try {
			$subject = $this->registry->findByDic($registration->getDic());
		} catch (DomainError) {
			return 'unavailable';
		}
		if (!$subject->isFound()) {
			return 'not_found';
		}
		$matches = $registration->getStatus() === VatStatus::Payer ? $subject->isPayer() : $subject->type === 'identified';
		return $matches ? 'confirmed' : 'different_type';
	}
}
