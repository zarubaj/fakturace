<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Shared\AuditLog;
use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Application\Shared\ValidationFailed;
use App\Model\Account\AccountRepository;
use App\Model\Account\Passkey;
use App\Model\Shared\DomainError;


/**
 * Uložení passkey po ověření odpovědi prohlížeče (výzva z StartPasskeyRegistrationHandler). Vyžaduje současné heslo –
 * uchycená session jinak nestačí k trvalému přístupu bez hesla (passkey přežije i změnu hesla).
 */
final class AddPasskeyHandler
{
	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly PasskeyCeremony $ceremony,
		private readonly PasswordConfirmation $confirmation,
		private readonly Transaction $transaction,
		private readonly AuditLog $audit,
	) {
	}


	/** @throws ValidationFailed name | password: password.invalid | DomainError passkey.invalid | passkey.already_registered */
	public function handle(TenantContext $ctx, PasskeyRelyingParty $rp, string $state, string $credentialJson, string $name, string $password): PasskeyDto
	{
		$name = trim($name);
		if ($name === '' || mb_strlen($name) > 100) {
			throw ValidationFailed::field('name', $name === '' ? 'required' : 'range');
		}
		$this->confirmation->confirm($ctx, $password);
		$verified = $this->ceremony->verifyRegistration($rp, $state, $credentialJson);
		return $this->transaction->run(function () use ($ctx, $verified, $name): PasskeyDto {
			if ($this->accounts->findPasskeyByCredentialId($verified->credentialId) !== null) {
				throw new DomainError('passkey.already_registered');
			}
			$user = $this->accounts->getUser((int) $ctx->userId);
			$passkey = new Passkey($user, $verified->credentialId, $verified->record, $name);
			$this->accounts->add($passkey);
			$this->transaction->flush();
			$this->audit->record($ctx, 'user.passkey_added', 'user', $user->getId(), ['passkey' => $passkey->getId(), 'name' => $name]);
			return PasskeyDto::from($passkey);
		});
	}
}
