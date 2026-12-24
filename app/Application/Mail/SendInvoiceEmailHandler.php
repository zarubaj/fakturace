<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Invoice\IssuedDocumentKind;
use App\Application\Company\CompanyMapper;
use App\Application\Invoice\InvoiceDto;
use App\Application\Pdf\InvoicePdfService;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Account\AccountRepository;
use App\Model\Company\CompanyRepository;
use App\Model\Document\Document;
use App\Model\Document\DocumentRepository;
use App\Model\Mail\DocumentDelivery;
use App\Model\Mail\MailRepository;
use App\Model\Mail\MailTemplateContent;
use App\Model\Mail\MailTemplateType;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/**
 * Odeslání faktury e-mailem: (A) načtení a vykreslení v transakci, (B) kontrola duplicity (MailDeduplicator)
 * a SMTP mimo transakci, (C) záznam odeslání + zámek dokladu (nebo záznam selhání) v druhé transakci. Selhání SMTP
 * doklad nezamkne a vrací MailSendFailed (502); stejná zpráva v okně → mail.duplicate (409), nic se neodešle.
 */
final class SendInvoiceEmailHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly AccountRepository $accounts,
		private readonly DocumentRepository $documents,
		private readonly MailRepository $mail,
		private readonly MailTemplateProvider $templates,
		private readonly MailTemplateRenderer $renderer,
		private readonly SmtpConnectionFactory $connections,
		private readonly Mailer $mailer,
		private readonly MailDeduplicator $duplicates,
		private readonly InvoicePdfService $pdf,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	/** @param array<mixed> $input MailInputs::send() */
	public function handle(TenantContext $ctx, int $id, array $input = [], IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): DocumentDeliveryDto
	{
		$ctx->requireScope('mail:send');
		$v = InputValidator::validate(MailInputs::send(), $input);

		// A) příprava zprávy
		/** @var array{Document, MailTemplateType, MailMessage, \App\Model\File\StoredFile|null, SmtpConnection, string, \App\Model\Company\Company} $prepared */
		$prepared = $this->transaction->run(function () use ($ctx, $id, $v, $kind): array {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$document = $this->documents->get($company->getId(), $id, type: $kind->documentType());
			if ($document->isDraft()) {
				throw new DomainError('invoice.send.not_issued');
			}
			$today = $this->clock->today();
			$invoice = InvoiceDto::from($document, $today);
			$type = isset($v['templateType']) ? MailTemplateType::from(CompanyMapper::str($v['templateType'])) : InvoiceEmailComposer::defaultTemplate($invoice);
			if (!InvoiceEmailComposer::isAllowed($type, $document)) {
				throw new DomainError('invoice.send.template_not_allowed', ['template' => $type->value]);
			}
			$settings = $this->mail->findSettings($company->getId());
			$smtp = $this->connections->create($settings);
			\assert($settings !== null);

			[, $stored] = $this->templates->resolve($company->getId(), $type);
			$content = new MailTemplateContent(
				CompanyMapper::strOrNull($v['subject'] ?? null) ?? $stored->subject,
				CompanyMapper::strOrNull($v['bodyHtml'] ?? null) ?? $stored->bodyHtml,
				CompanyMapper::strOrNull($v['bodyText'] ?? null) ?? $stored->bodyText,
				isset($v['attachPdf']) ? (bool) $v['attachPdf'] : $stored->attachPdf,
			);
			MailTemplateRenderer::assertValid($content);
			$rendered = $this->renderer->render($content, $invoice, $today, $company->getWeb());

			$to = self::addresses($v['to'] ?? []) ?: InvoiceEmailComposer::recipients($document);
			if ($to === []) {
				throw ValidationFailed::field('to', 'mail.recipient_required');
			}
			$bcc = self::addresses($v['bcc'] ?? []);
			if ($settings->isBccSelf() && !in_array($settings->getFromEmail(), $bcc, true)) {
				$bcc[] = $settings->getFromEmail();
			}
			$attachments = $rendered->inlineAttachments();
			$attachment = null;
			if ($content->attachPdf) {
				$pdf = $this->pdf->content($document);
				$attachments[] = new MailAttachment($pdf->filename, $pdf->content, 'application/pdf');
				$attachment = $document->getPdfFile();
			}
			$message = new MailMessage(
				fromEmail: $settings->getFromEmail(),
				fromName: $settings->getFromName(),
				to: $to,
				cc: self::addresses($v['cc'] ?? []),
				bcc: $bcc,
				replyTo: $settings->getReplyTo(),
				subject: $rendered->subject,
				html: $rendered->bodyHtml,
				text: $rendered->bodyText,
				attachments: $attachments,
			);
			return [$document, $type, $message, $attachment, $smtp, $rendered->bodyHtmlInline(), $company];
		});
		[$document, $type, $message, $attachment, $smtp, $htmlForRecord, $company] = $prepared;

		// B) stejná zpráva v okně se neodešle znovu (bez záznamu odeslání, jen audit); SMTP mimo transakci
		try {
			$reservation = $this->duplicates->reserve($company, $smtp, $message);
		} catch (DomainError $e) {
			$this->transaction->run(fn() => $this->audit->record($ctx, 'document.email_duplicate', 'document', $document->getId(), [
				'template' => $type->value, 'to' => $message->to,
			]));
			throw $e;
		}
		$messageId = null;
		$error = null;
		try {
			$messageId = $this->mailer->send($smtp, $message);
		} catch (MailSendFailed $e) {
			$error = $e->error();
			$this->duplicates->release($reservation);
		}

		// C) záznam a zámek
		$delivery = $this->transaction->run(function () use ($ctx, $document, $type, $message, $attachment, $messageId, $error, $htmlForRecord): DocumentDelivery {
			$now = $this->clock->now();
			$user = $ctx->userId === null ? null : $this->accounts->getUser($ctx->userId);
			$delivery = DocumentDelivery::email(
				$document, $type, $message->to, $message->cc, $message->bcc, $message->subject, $htmlForRecord, $message->text,
				$attachment, $messageId, $error, $now, $user, $ctx->channel,
			);
			$this->mail->add($delivery);
			if ($error === null) {
				$document->markSent($now, $now);
			}
			$this->transaction->flush();
			$this->audit->record($ctx, $error === null ? 'document.email_sent' : 'document.email_failed', 'document', $document->getId(), [
				'deliveryId' => $delivery->getId(), 'template' => $type->value, 'to' => $message->to, 'error' => $error,
			]);
			return $delivery;
		});
		if ($error !== null) {
			throw new MailSendFailed($error);
		}
		return DocumentDeliveryDto::from($delivery);
	}


	/**
	 * @param mixed $values
	 * @return list<string>
	 */
	private static function addresses(mixed $values): array
	{
		$out = [];
		foreach ((array) $values as $value) {
			$value = mb_strtolower(trim(CompanyMapper::str($value)));
			if ($value !== '' && !in_array($value, $out, true)) {
				$out[] = $value;
			}
		}
		return $out;
	}
}
