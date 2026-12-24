<?php

declare(strict_types=1);

namespace App\Application\Company;

use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Account\AccountRepository;
use App\Model\Company\Company;
use App\Model\Company\CompanyDefaults;
use App\Model\Company\CompanyRepository;
use App\Model\Mail\MailRepository;
use App\Model\Mail\MailTemplate;
use App\Model\Mail\MailTemplateDefaults;
use App\Model\Mail\MailTemplateType;
use App\Model\NumberSeries\NumberSeries;
use App\Model\NumberSeries\NumberSeriesRepository;


/** Nová firma účtu s výchozími jednotkami, způsoby úhrady, řadou FV a šablonami e-mailů. */
final class CreateCompanyHandler
{
	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly CompanyRepository $companies,
		private readonly NumberSeriesRepository $series,
		private readonly MailRepository $mail,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @param array<mixed> $input */
	public function handle(TenantContext $ctx, array $input): CompanyDto
	{
		$ctx->requireScope('settings:write');
		$data = CompanyMapper::companyData(InputValidator::validate(CompanyInputs::company(), $input));
		return $this->transaction->run(function () use ($ctx, $data): CompanyDto {
			$company = new Company($this->accounts->get($ctx->accountId), $data->name, $data->legalForm, $data->ico, $data->address);
			$company->update($data);
			$this->companies->add($company);
			foreach (CompanyDefaults::create($company) as $entity) {
				$entity instanceof NumberSeries ? $this->series->add($entity) : $this->companies->add($entity);
			}
			// výchozí texty e-mailů (firma si je upraví v Nastavení → E-maily)
			foreach (MailTemplateType::cases() as $type) {
				$this->mail->add(new MailTemplate($company, $type, MailTemplateDefaults::content($type), null));
			}
			$this->transaction->flush();
			$this->audit->record($ctx->withCompany($company->getId()), 'company.created', 'company', $company->getId());
			return CompanyDto::from($company);
		});
	}
}
