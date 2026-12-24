<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Application\Shared\TenantContext;
use App\Application\Shared\Transaction;
use App\Model\Account\AccountRepository;


/** Volby pro vytvoření passkey v prohlížeči (už registrované passkey uživatele se vyloučí). */
final class StartPasskeyRegistrationHandler
{
	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly PasskeyCeremony $ceremony,
		private readonly Transaction $transaction,
	) {
	}


	public function handle(TenantContext $ctx, PasskeyRelyingParty $rp): PasskeyChallenge
	{
		$user = $this->accounts->getUser((int) $ctx->userId);
		$handle = $user->getPasskeyHandle() ?? $this->transaction->run(static function () use ($user): string {
			$user->assignPasskeyHandle(rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='));
			return (string) $user->getPasskeyHandle();
		});
		return $this->ceremony->registrationOptions(
			$rp,
			$handle,
			$user->getEmail(),
			$user->getName(),
			array_map(static fn($p) => $p->getCredentialId(), $this->accounts->passkeysOf($user->getId())),
		);
	}
}
