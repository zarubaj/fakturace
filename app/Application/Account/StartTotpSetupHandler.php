<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Pdf\QrPaymentImage;
use App\Application\Shared\TenantContext;
use App\Model\Account\AccountRepository;
use App\Model\Shared\DomainError;


/** Začátek zapnutí TOTP: nový klíč a QR kód; nic se neukládá, dokud uživatel nepotvrdí první kód. */
final class StartTotpSetupHandler
{
	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly Totp $totp,
		private readonly QrPaymentImage $qr,
	) {
	}


	/**
	 * @param string|null $sealedSecret rozpracovaný klíč (opakované zobrazení po chybném kódu), null = nový
	 * @throws DomainError totp.already_enabled
	 */
	public function handle(TenantContext $ctx, string $issuer, ?string $sealedSecret = null): TotpSetupDto
	{
		$user = $this->accounts->getUser((int) $ctx->userId);
		if ($user->isTotpEnabled()) {
			throw new DomainError('totp.already_enabled');
		}
		$sealed = $sealedSecret !== null && $this->totp->displaySecret($sealedSecret) !== '' ? $sealedSecret : $this->totp->newSealedSecret();
		$uri = $this->totp->provisioningUri($sealed, $user->getEmail(), $issuer);
		return new TotpSetupDto($sealed, $this->totp->displaySecret($sealed), $uri, $this->qr->svg($uri, 200));
	}
}
