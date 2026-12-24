<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Company\CompanyMapper;
use App\Application\Invoice\InvoiceDto;
use App\Application\Schema\InputValidator;
use App\Application\Shared\TenantContext;
use App\Model\Company\Company;
use App\Model\Company\CompanyRepository;
use App\Model\Document\DocumentFilter;
use App\Model\Document\DocumentRepository;
use App\Model\Document\DocumentStatus;
use App\Model\Document\DocumentType;
use App\Model\Mail\MailTemplateType;
use App\Model\Mail\MailTemplateContent;
use App\Model\Shared\Clock;


/**
 * Náhled šablony (uložené nebo neuloženého návrhu) nad poslední vystavenou fakturou firmy; firma bez faktur
 * dostane ukázková data.
 */
final class PreviewMailTemplateQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly DocumentRepository $documents,
		private readonly MailTemplateProvider $templates,
		private readonly MailTemplateRenderer $renderer,
		private readonly Clock $clock,
	) {
	}


	/** @param array<mixed> $input MailInputs::preview() */
	public function handle(TenantContext $ctx, string $type, array $input = []): RenderedMailDto
	{
		$ctx->requireScope('mail:read');
		$templateType = ListMailTemplatesQuery::type($type);
		$v = InputValidator::validate(MailInputs::preview(), $input);
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		[, $stored] = $this->templates->resolve($company->getId(), $templateType);
		$content = new MailTemplateContent(
			CompanyMapper::strOrNull($v['subject'] ?? null) ?? $stored->subject,
			CompanyMapper::strOrNull($v['bodyHtml'] ?? null) ?? $stored->bodyHtml,
			CompanyMapper::strOrNull($v['bodyText'] ?? null) ?? $stored->bodyText,
			$stored->attachPdf,
		);
		MailTemplateRenderer::assertValid($content);
		$today = $this->clock->today();
		$invoice = isset($v['invoiceId'])
			? InvoiceDto::from($this->documents->get($company->getId(), (int) $v['invoiceId']), $today)
			: $this->sampleInvoice($company, $today, $templateType);
		return $this->renderer->render($content, $invoice, $today, $company->getWeb());
	}


	/** náhled nad posledním vystaveným dokladem typu šablony (výzva / opravný doklad / faktura), jinak nad ukázkovým */
	private function sampleInvoice(Company $company, \DateTimeImmutable $today, MailTemplateType $templateType): InvoiceDto
	{
		$type = match (true) {
			$templateType->isProforma() => DocumentType::Proforma,
			$templateType === MailTemplateType::CorrectionIssued => DocumentType::Correction,
			default => DocumentType::Invoice,
		};
		$issued = $this->documents->list($company->getId(), new DocumentFilter(status: DocumentStatus::Issued, types: [$type]), 1, 1)['items'];
		if ($issued !== []) {
			return InvoiceDto::from($issued[0], $today);
		}
		$sample = SampleInvoice::create($this->companies, $company, $today);
		return $type === DocumentType::Invoice ? $sample : new InvoiceDto(...array_replace(get_object_vars($sample), ['type' => $type->value]));
	}
}
