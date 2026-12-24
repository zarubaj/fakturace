<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Model\Mail\MailRepository;
use App\Model\Mail\MailTemplate;
use App\Model\Mail\MailTemplateContent;
use App\Model\Mail\MailTemplateDefaults;
use App\Model\Mail\MailTemplateType;


/** Šablona firmy pro typ: uložená, jinak výchozí text (firma bez záznamu nebo nový typ šablony). */
final class MailTemplateProvider
{
	public function __construct(
		private readonly MailRepository $mail,
	) {
	}


	/** @return array{MailTemplate|null, MailTemplateContent} */
	public function resolve(int $companyId, MailTemplateType $type): array
	{
		$template = $this->mail->findTemplate($companyId, $type);
		return [$template, $template?->content() ?? MailTemplateDefaults::content($type)];
	}


	public function dto(int $companyId, MailTemplateType $type): MailTemplateDto
	{
		[$template, $content] = $this->resolve($companyId, $type);
		return MailTemplateDto::from($type, $template, $content);
	}
}
