<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Shared\Dto;
use App\Application\Shared\Formats;
use App\Model\Company\Company;
use App\Model\Mail\MailSettings;


/** Nastavení odesílání firmy – bez hesla (jen příznak hasPassword). */
final readonly class MailSettingsDto extends Dto
{
	public function __construct(
		/** false = firma zatím nastavení neuložila (výchozí hodnoty) */
		public bool $configured,
		public bool $enabled,
		/** zapnuto a vyplněný server i odesílatel */
		public bool $usable,
		public string $smtpHost,
		public int $smtpPort,
		/** none | ssl | tls */
		public string $smtpEncryption,
		public ?string $smtpUsername,
		public bool $hasPassword,
		public string $fromEmail,
		public string $fromName,
		public ?string $replyTo,
		public bool $bccSelf,
		public ?string $lastTestAt,
		public ?bool $lastTestOk,
		public ?string $lastTestError,
	) {
	}


	public static function from(?MailSettings $s, Company $company): self
	{
		if ($s === null) {
			return new self(false, false, false, '', 587, 'tls', null, false, $company->getEmail() ?? '', $company->getName(), null, false, null, null, null);
		}
		return new self(
			true, $s->isEnabled(), $s->isUsable(), $s->getSmtpHost(), $s->getSmtpPort(), $s->getSmtpEncryption()->value, $s->getSmtpUsername(),
			$s->hasPassword(), $s->getFromEmail(), $s->getFromName(), $s->getReplyTo(), $s->isBccSelf(),
			Formats::dateTime($s->getLastTestAt()), $s->getLastTestOk(), $s->getLastTestError(),
		);
	}
}
