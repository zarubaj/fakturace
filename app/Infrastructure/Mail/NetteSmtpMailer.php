<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use App\Application\Mail\Mailer;
use App\Application\Mail\MailMessage;
use App\Application\Mail\MailSendFailed;
use App\Application\Mail\SmtpConnection;
use App\Infrastructure\Network\OutboundBlocked;
use App\Infrastructure\Network\OutboundGuard;
use App\Model\Mail\SmtpEncryption;
use Nette\Mail\Message;
use Nette\Mail\SendException;
use Nette\Mail\SmtpMailer;


/**
 * Odeslání přes nette/mail SmtpMailer sestavený z nastavení firmy pro každé odeslání (různé SMTP per firma).
 * Host SMTP ověří OutboundGuard (žádné privátní sítě mimo konfiguraci); spojení jde na ověřenou IP,
 * certifikát TLS se ověřuje proti zadanému názvu hostu.
 */
final class NetteSmtpMailer implements Mailer
{
	private const int TimeoutSeconds = 20;


	public function __construct(
		private readonly OutboundGuard $guard,
	) {
	}


	public function send(SmtpConnection $smtp, MailMessage $message): string
	{
		$mail = new Message;
		$mail->setFrom($message->fromEmail, $message->fromName !== '' ? $message->fromName : null);
		foreach ($message->to as $to) {
			$mail->addTo($to);
		}
		foreach ($message->cc as $cc) {
			$mail->addCc($cc);
		}
		foreach ($message->bcc as $bcc) {
			$mail->addBcc($bcc);
		}
		if ($message->replyTo !== null && $message->replyTo !== '') {
			$mail->addReplyTo($message->replyTo);
		}
		$mail->setSubject($message->subject);
		// vložené obrázky (QR platba): multipart/related s Content-ID, v HTML cid:<id> – bez externích URL
		$html = $message->html;
		foreach ($message->attachments as $attachment) {
			if ($attachment->contentId === null) {
				$mail->addAttachment($attachment->filename, $attachment->content, $attachment->mimeType);
				continue;
			}
			$part = $mail->addEmbeddedFile($attachment->filename, $attachment->content, $attachment->mimeType);
			$cid = $part->getHeader('Content-ID');
			$html = str_replace('cid:' . $attachment->contentId, 'cid:' . trim(is_string($cid) ? $cid : '', '<>'), $html);
		}
		$mail->setHtmlBody($html);
		$mail->setBody($message->text);

		try {
			$ip = $this->guard->resolve($smtp->host);
		} catch (OutboundBlocked $e) {
			throw new MailSendFailed($e->getMessage(), $e);
		}
		$mailer = new SmtpMailer(
			host: str_contains($ip, ':') ? "[$ip]" : $ip,
			port: $smtp->port,
			username: $smtp->username ?? '',
			password: $smtp->password ?? '',
			encryption: match ($smtp->encryption) {
				SmtpEncryption::Ssl => 'ssl',
				SmtpEncryption::Tls => 'tls',
				SmtpEncryption::None => null,
			},
			timeout: self::TimeoutSeconds,
			streamOptions: ['ssl' => ['peer_name' => trim($smtp->host, '[]')]],
		);
		try {
			$mailer->send($mail);
		} catch (SendException $e) {
			throw new MailSendFailed($e->getMessage(), $e);
		}
		$header = $mail->getHeader('Message-ID');
		return is_string($header) ? trim($header, '<>') : '';
	}
}
