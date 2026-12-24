<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Company\CompanyMapper;
use App\Application\Schema\InputValidator;
use App\Application\Shared\AuditLog;
use App\Application\Shared\FieldError;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Company\CompanyRepository;
use App\Model\Mail\MailRepository;
use App\Model\Mail\MailSettings;
use App\Model\Mail\MailSettingsData;
use App\Model\Mail\SmtpEncryption;


/** Uloží SMTP a odesílatele firmy; heslo se šifruje, prázdné heslo ve vstupu ponechá uložené. */
final class UpdateMailSettingsHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly MailRepository $mail,
		private readonly SecretSealer $sealer,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @param array<mixed> $input MailInputs::settings() */
	public function handle(TenantContext $ctx, array $input): MailSettingsDto
	{
		$ctx->requireScope('mail:write');
		$v = InputValidator::validate(MailInputs::settings(), $input);
		$enabled = (bool) ($v['enabled'] ?? true);
		$host = CompanyMapper::strOrNull($v['smtpHost'] ?? null) ?? '';
		$fromEmail = CompanyMapper::strOrNull($v['fromEmail'] ?? null) ?? '';
		// vypnuté odesílání jde uložit i nevyplněné
		$missing = $enabled ? array_keys(array_filter(['smtpHost' => $host, 'fromEmail' => $fromEmail], static fn(string $x) => $x === '')) : [];
		if ($missing !== []) {
			throw new ValidationFailed(array_map(static fn(string $field) => new FieldError($field, 'required'), $missing));
		}
		$password = CompanyMapper::strOrNull($v['smtpPassword'] ?? null);
		return $this->transaction->run(function () use ($ctx, $v, $password, $enabled, $host, $fromEmail): MailSettingsDto {
			$company = $this->companies->get($ctx->accountId, $ctx->companyId());
			$data = new MailSettingsData(
				enabled: $enabled,
				smtpHost: $host,
				smtpPort: (int) ($v['smtpPort'] ?? 587),
				smtpEncryption: SmtpEncryption::from(CompanyMapper::str($v['smtpEncryption'] ?? 'tls')),
				smtpUsername: CompanyMapper::strOrNull($v['smtpUsername'] ?? null),
				sealedPassword: $password === null ? null : $this->sealer->seal($password),
				clearPassword: (bool) ($v['clearPassword'] ?? false),
				fromEmail: $fromEmail,
				fromName: CompanyMapper::strOrNull($v['fromName'] ?? null) ?? $company->getName(),
				replyTo: CompanyMapper::strOrNull($v['replyTo'] ?? null),
				bccSelf: (bool) ($v['bccSelf'] ?? false),
			);
			$settings = $this->mail->findSettings($company->getId());
			if ($settings === null) {
				$settings = new MailSettings($company, $data);
				$this->mail->add($settings);
			} else {
				$settings->update($data);
			}
			$this->transaction->flush();
			$this->audit->record($ctx, 'mail_settings.updated', 'mail_settings', $settings->getId(), [
				'enabled' => $settings->isEnabled(), 'smtpHost' => $settings->getSmtpHost(), 'fromEmail' => $settings->getFromEmail(),
				'passwordChanged' => $password !== null || $data->clearPassword,
			]);
			return MailSettingsDto::from($settings, $company);
		});
	}
}
