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


/** Zkušební e-mail přes SMTP firmy; výsledek (čas, úspěch, chyba) se uloží k nastavení. */
final class SendTestEmailHandler
{
	public function __construct(
		private readonly CompanyRepository $companies,
		private readonly MailRepository $mail,
		private readonly SmtpConnectionFactory $connections,
		private readonly Mailer $mailer,
		private readonly MailDeduplicator $duplicates,
		private readonly OwnMailRecipients $ownRecipients,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
		private readonly Clock $clock,
	) {
	}


	/** @param array<mixed> $input MailInputs::test() */
	public function handle(TenantContext $ctx, array $input): MailTestResultDto
	{
		$ctx->requireScope('mail:write');
		$v = InputValidator::validate(MailInputs::test(), $input);
		$to = CompanyMapper::str($v['to']);
		$company = $this->companies->get($ctx->accountId, $ctx->companyId());
		$settings = $this->mail->findSettings($company->getId());
		$smtp = $this->connections->create($settings);
		\assert($settings !== null);
		$this->ownRecipients->assertOwn($ctx, $settings, $to);
		$message = new MailMessage(
			fromEmail: $settings->getFromEmail(),
			fromName: $settings->getFromName(),
			to: [$to],
			cc: [],
			bcc: [],
			replyTo: $settings->getReplyTo(),
			subject: 'Fakturace – zkušební e-mail (' . $company->getName() . ')',
			html: '<p>Zkušební e-mail z aplikace Fakturace. Nastavení SMTP firmy <strong>' . htmlspecialchars($company->getName(), ENT_QUOTES | ENT_HTML5) . '</strong> funguje.</p>',
			text: 'Zkušební e-mail z aplikace Fakturace. Nastavení SMTP firmy ' . $company->getName() . ' funguje.',
		);

		// stejný zkušební e-mail (adresa, SMTP) v okně znovu neodejde; odeslání mimo DB transakci
		try {
			$reservation = $this->duplicates->reserve($company, $smtp, $message);
		} catch (DomainError $e) {
			$this->transaction->run(fn() => $this->audit->record($ctx, 'mail_settings.test_duplicate', 'mail_settings', $settings->getId(), ['to' => $to]));
			throw $e;
		}
		$error = null;
		try {
			$this->mailer->send($smtp, $message);
		} catch (MailSendFailed $e) {
			$error = $e->error();
			$this->duplicates->release($reservation);
		}
		$this->transaction->run(function () use ($ctx, $settings, $to, $error): void {
			$settings->recordTest($this->clock->now(), $error);
			$this->audit->record($ctx, $error === null ? 'mail_settings.test_sent' : 'mail_settings.test_failed', 'mail_settings', $settings->getId(), ['to' => $to, 'error' => $error]);
		});
		return new MailTestResultDto($error === null, $to, $error);
	}
}
