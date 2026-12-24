<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Company\CompanyMapper;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Company\CompanyRepository;
use App\Model\Mail\MailRepository;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/**
 * Odešle náhled šablony (uložené nebo neuloženého návrhu) na zadanou adresu přes SMTP firmy – stejný obsah jako
 * PreviewMailTemplateQuery, bez přílohy, bez záznamu odeslání a bez vlivu na doklad. Chyba SMTP → MailSendFailed,
 * stejný náhled v okně MailDeduplicator → mail.duplicate.
 */
final class SendMailTemplatePreviewHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly MailRepository $mail,
		private readonly PreviewMailTemplateQuery $preview,
		private readonly SmtpConnectionFactory $connections,
		private readonly Mailer $mailer,
		private readonly MailDeduplicator $duplicates,
		private readonly OwnMailRecipients $ownRecipients,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	/** @param array<mixed> $input MailInputs::previewSend() */
	public function handle(TenantContext $ctx, string $type, array $input): MailTestResultDto
	{
		$ctx->requireScope('mail:write');
		$v = InputValidator::validate(MailInputs::previewSend(), $input);
		$to = CompanyMapper::str($v['to']);
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$settings = $this->mail->findSettings($company->getId());
		$smtp = $this->connections->create($settings);
		\assert($settings !== null);
		$this->ownRecipients->assertOwn($ctx, $settings, $to);
		$rendered = $this->preview->handle($ctx, $type, array_intersect_key($v, array_flip(['subject', 'bodyHtml', 'bodyText', 'invoiceId'])));
		$message = new MailMessage(
			fromEmail: $settings->getFromEmail(),
			fromName: $settings->getFromName(),
			to: [$to],
			cc: [],
			bcc: [],
			replyTo: $settings->getReplyTo(),
			subject: '[Náhled] ' . $rendered->subject,
			html: $rendered->bodyHtml,
			text: $rendered->bodyText,
			attachments: $rendered->inlineAttachments(),
		);
		try {
			$reservation = $this->duplicates->reserve($company, $smtp, $message);
		} catch (DomainError $e) {
			$this->transaction->run(fn() => $this->audit->record($ctx, 'mail_template.preview_duplicate', 'mail_template', null, ['type' => $type, 'to' => $to]));
			throw $e;
		}
		$error = null;
		try {
			$this->mailer->send($smtp, $message);
		} catch (MailSendFailed $e) {
			$error = $e->error();
			$this->duplicates->release($reservation);
		}
		$this->transaction->run(function () use ($ctx, $type, $to, $error): void {
			$this->audit->record($ctx, $error === null ? 'mail_template.preview_sent' : 'mail_template.preview_failed', 'mail_template', null, [
				'type' => $type, 'to' => $to, 'error' => $error, 'at' => $this->clock->now()->format(\DATE_ATOM),
			]);
		});
		if ($error !== null) {
			throw new MailSendFailed($error);
		}
		return new MailTestResultDto(true, $to, null);
	}
}
