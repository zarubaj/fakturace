<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Company\CompanyMapper;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Account\AccountRepository;
use App\Model\Company\CompanyRepository;
use App\Model\Mail\MailRepository;
use App\Model\Mail\MailTemplate;
use App\Model\Mail\MailTemplateContent;


/** Uloží šablonu e-mailu firmy (založí záznam, pokud firma zatím používala výchozí text). */
final class UpdateMailTemplateHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly AccountRepository $accounts,
		private readonly MailRepository $mail,
		private readonly MailTemplateProvider $templates,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @param array<mixed> $input MailInputs::template() */
	public function handle(TenantContext $ctx, string $type, array $input): MailTemplateDto
	{
		$ctx->requireScope('mail:write');
		$templateType = ListMailTemplatesQuery::type($type);
		$v = InputValidator::validate(MailInputs::template(), $input);
		$content = new MailTemplateContent(
			CompanyMapper::str($v['subject']),
			CompanyMapper::str($v['bodyHtml']),
			CompanyMapper::strOrNull($v['bodyText'] ?? null),
			(bool) ($v['attachPdf'] ?? true),
		);
		MailTemplateRenderer::assertValid($content);
		return $this->transaction->run(function () use ($ctx, $templateType, $content): MailTemplateDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$user = $ctx->userId === null ? null : $this->accounts->getUser($ctx->userId);
			[$template] = $this->templates->resolve($company->getId(), $templateType);
			if ($template === null) {
				$template = new MailTemplate($company, $templateType, $content, $user);
				$this->mail->add($template);
			} else {
				$template->update($content, $user);
			}
			$this->transaction->flush();
			$this->audit->record($ctx, 'mail_template.updated', 'mail_template', $template->getId(), ['type' => $templateType->value]);
			return MailTemplateDto::from($templateType, $template, $template->content());
		});
	}
}
