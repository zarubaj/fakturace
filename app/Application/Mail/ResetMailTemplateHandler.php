<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;
use App\Model\Mail\MailRepository;
use App\Model\Mail\MailTemplateDefaults;


/** Obnoví výchozí text šablony (smaže uložený záznam firmy). */
final class ResetMailTemplateHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly MailRepository $mail,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	public function handle(TenantContext $ctx, string $type): MailTemplateDto
	{
		$ctx->requireScope('mail:write');
		$templateType = ListMailTemplatesQuery::type($type);
		return $this->transaction->run(function () use ($ctx, $templateType): MailTemplateDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$template = $this->mail->findTemplate($company->getId(), $templateType);
			if ($template !== null) {
				$this->mail->remove($template);
				$this->audit->record($ctx, 'mail_template.reset', 'mail_template', $template->getId(), ['type' => $templateType->value]);
			}
			return MailTemplateDto::from($templateType, null, MailTemplateDefaults::content($templateType));
		});
	}
}
