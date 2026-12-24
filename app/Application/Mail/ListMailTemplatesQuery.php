<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Shared\TenantContext;
use App\Model\Company\CompanyRepository;
use App\Model\Mail\MailTemplateType;
use App\Model\Shared\NotFound;


final class ListMailTemplatesQuery
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly MailTemplateProvider $templates,
	) {
	}


	/** @return list<MailTemplateDto> všechny typy (uložené i výchozí) */
	public function handle(TenantContext $ctx): array
	{
		$ctx->requireScope('mail:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return array_map(fn(MailTemplateType $type) => $this->templates->dto($company->getId(), $type), MailTemplateType::cases());
	}


	public function get(TenantContext $ctx, string $type): MailTemplateDto
	{
		$ctx->requireScope('mail:read');
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		return $this->templates->dto($company->getId(), self::type($type));
	}


	/** @throws NotFound neznámý typ */
	public static function type(string $type): MailTemplateType
	{
		return MailTemplateType::tryFrom($type) ?? throw NotFound::entity('mail_template', $type);
	}
}
