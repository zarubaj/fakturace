<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Invoice\IssuedDocumentKind;
use App\Application\Company\CompanyMapper;
use App\Application\Invoice\InvoiceDto;
use App\Application\Schema\InputValidator;
use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentRepository;
use App\Model\Mail\MailRepository;
use App\Model\Mail\MailTemplateType;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/** Předvyplnění dialogu odeslání faktury: šablona (podle stavu nebo zvolená), příjemci, vykreslený text. */
final class PrepareInvoiceEmailQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly MailRepository $mail,
		private readonly MailTemplateProvider $templates,
		private readonly MailTemplateRenderer $renderer,
		private readonly Clock $clock,
	) {
	}


	/** @param array<mixed> $input MailInputs::prepare() */
	public function handle(TenantContext $ctx, int $id, array $input = [], IssuedDocumentKind $kind = IssuedDocumentKind::Invoice): EmailDraftDto
	{
		$ctx->requireScope('mail:read');
		$v = InputValidator::validate(MailInputs::prepare(), $input);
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
		[, $content] = $this->templates->resolve($company->getId(), $type);
		$rendered = $this->renderer->render($content, $invoice, $today, $company->getWeb());
		$settings = $this->mail->findSettings($company->getId());
		return new EmailDraftDto(
			templateType: $type->value,
			allowedTemplates: array_map(static fn(MailTemplateType $t) => $t->value, InvoiceEmailComposer::allowedTemplates($document)),
			to: InvoiceEmailComposer::recipients($document),
			subject: $rendered->subject,
			bodyHtml: $rendered->bodyHtmlInline(),
			bodyText: $rendered->bodyText,
			attachPdf: $content->attachPdf,
			mailUsable: $settings?->isUsable() ?? false,
		);
	}
}
