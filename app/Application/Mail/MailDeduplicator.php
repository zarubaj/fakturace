<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Shared\Transaction;
use App\Model\Company\Company;
use App\Model\Mail\MailFingerprint;
use App\Model\Mail\MailRepository;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/**
 * Ochrana před opakovaným odesláním stejného e-mailu (dvojklik, opakované volání API / MCP, spam testovacími
 * e-maily): otisk zprávy (SMTP účet, odesílatel, adresy, předmět, HTML, text, přílohy) se před odesláním porovná
 * s odeslanými za posledních $windowMinutes minut ve firmě. Shoda = mail.duplicate (REST 409), nic se neodešle
 * a nevznikne záznam odeslání. Kontrola a rezervace otisku běží pod zámkem nastavení e-mailů firmy (souběžná
 * odeslání); selhání SMTP rezervaci uvolní. $windowMinutes = 0 kontrolu vypne.
 */
final class MailDeduplicator
{
	public function __construct(
		private readonly MailRepository $mail,
		private readonly Transaction $transaction,
		private readonly Clock $clock,
		private readonly int $windowMinutes = 60,
	) {
	}


	/** @throws DomainError mail.duplicate */
	public function reserve(Company $company, SmtpConnection $smtp, MailMessage $message): ?MailFingerprint
	{
		if ($this->windowMinutes <= 0) {
			return null;
		}
		$fingerprint = self::fingerprint($smtp, $message);
		return $this->transaction->run(function () use ($company, $fingerprint): MailFingerprint {
			$this->mail->lockSettings($company->getId());
			$now = $this->clock->now();
			$last = $this->mail->lastFingerprint($company->getId(), $fingerprint, $now->modify("-{$this->windowMinutes} minutes"));
			if ($last !== null) {
				$wait = max(1, (int) ceil(($last->getSentAt()->getTimestamp() + $this->windowMinutes * 60 - $now->getTimestamp()) / 60));
				throw new DomainError('mail.duplicate', ['sentAt' => $last->getSentAt()->format('j. n. Y H:i'), 'wait' => $wait]);
			}
			$this->mail->purgeFingerprints($now->modify("-{$this->windowMinutes} minutes")->modify('-1 day'));
			$record = new MailFingerprint($company, $fingerprint, $now);
			$this->mail->add($record);
			$this->transaction->flush();
			return $record;
		});
	}


	/** selhání SMTP: zprávu jde poslat znovu hned */
	public function release(?MailFingerprint $record): void
	{
		if ($record !== null) {
			$this->transaction->run(function () use ($record): void {
				$this->mail->remove($record);
				$this->transaction->flush();
			});
		}
	}


	public static function fingerprint(SmtpConnection $smtp, MailMessage $message): string
	{
		$sorted = static function (array $addresses): array {
			$addresses = array_map(static fn(string $a): string => mb_strtolower(trim($a)), $addresses);
			sort($addresses);
			return $addresses;
		};
		return hash('sha256', (string) json_encode([
			'smtp' => [mb_strtolower($smtp->host), $smtp->port, $smtp->username],
			'from' => [mb_strtolower($message->fromEmail), $message->fromName, $message->replyTo],
			'to' => $sorted($message->to),
			'cc' => $sorted($message->cc),
			'bcc' => $sorted($message->bcc),
			'subject' => $message->subject,
			'html' => hash('sha256', $message->html),
			'text' => hash('sha256', $message->text),
			'attachments' => array_map(
				static fn(MailAttachment $a): array => [$a->filename, $a->mimeType, $a->contentId, hash('sha256', $a->content)],
				$message->attachments,
			),
		], JSON_THROW_ON_ERROR));
	}
}
