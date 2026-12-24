<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\Mail\MailRepository;


final class GetMailSettingsQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly MailRepository $mail,
	) {
	}


	public function handle(TenantContext $ctx): MailSettingsDto
	{
		$ctx->requireScope('mail:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return MailSettingsDto::from($this->mail->findSettings($company->getId()), $company);
	}
}
