<?php

declare(strict_types=1);

namespace App\Application\Mail;

use App\Application\Shared\TenantContext;
use App\Application\Shared\ValidationFailed;
use App\Model\Account\AccountRepository;
use App\Model\Mail\MailSettings;


/**
 * Zkušební e-mail a náhled šablony smí jít jen na vlastní adresy: přihlašovací e-mail uživatele (token s uživatelem,
 * web) a odesílatel / Reply-To z nastavení firmy – přes API ani MCP nejde SMTP firmy použít k rozesílání komukoli.
 */
final class OwnMailRecipients
{
	public function __construct(
		private readonly AccountRepository $accounts,
	) {
	}


	/** @throws ValidationFailed to: mail.recipient_not_own */
	public function assertOwn(TenantContext $ctx, MailSettings $settings, string $to): void
	{
		$allowed = [$settings->getFromEmail(), $settings->getReplyTo()];
		if ($ctx->userId !== null) {
			$allowed[] = $this->accounts->getUser($ctx->userId)->getEmail();
		}
		$allowed = array_map(static fn(string $email): string => mb_strtolower(trim($email)), array_filter($allowed, is_string(...)));
		if (!in_array(mb_strtolower(trim($to)), $allowed, true)) {
			throw ValidationFailed::field('to', 'mail.recipient_not_own');
		}
	}
}
