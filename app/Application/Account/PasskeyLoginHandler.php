<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Model\Account\AccountRepository;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/**
 * Přihlášení passkey: ověření podpisu výzvy, čítače a příslušnosti k uživateli. Passkey s ověřením uživatele
 * (PIN, biometrie) je sám dvoufázový – TOTP se nevyžaduje.
 */
final class PasskeyLoginHandler
{
	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly PasskeyCeremony $ceremony,
		private readonly LoginService $login,
		private readonly Clock $clock,
	) {
	}


	/** @throws DomainError passkey.unknown | passkey.invalid | auth.no_account */
	public function handle(PasskeyRelyingParty $rp, string $state, string $credentialJson): AuthenticatedUser
	{
		$credentialId = $this->ceremony->credentialIdOf($credentialJson);
		$passkey = $credentialId === null ? null : $this->accounts->findPasskeyByCredentialId($credentialId);
		if ($passkey === null) {
			throw new DomainError('passkey.unknown');
		}
		$user = $passkey->getUser();
		$record = $this->ceremony->verifyLogin($rp, $state, $credentialJson, $passkey->getRecord(), (string) $user->getPasskeyHandle());
		return $this->login->complete($user, function () use ($passkey, $record): void {
			$passkey->used($record, $this->clock->now());
		});
	}
}
