<?php

declare(strict_types=1);

namespace App\Application\Account;

use App\Model\Account\AccountRepository;
use App\Model\Shared\Clock;
use App\Model\Shared\DomainError;


/**
 * Druhý krok přihlášení: kód z aplikace (TOTP) nebo jednorázový záložní kód. Sdílí rate limit s heslem
 * (10 chybných pokusů / 15 min na e-mail i IP); použitý kód nejde zopakovat.
 */
final class CompleteTotpLoginHandler
{
	public function __construct(
		private readonly AccountRepository $accounts,
		private readonly Totp $totp,
		private readonly LoginThrottle $throttle,
		private readonly LoginService $login,
		private readonly Clock $clock,
	) {
	}


	/**
	 * @param int $userId uživatel s ověřeným heslem (AuthenticateHandler vrátil totpRequired)
	 * @throws DomainError auth.throttled | auth.totp_invalid | auth.no_account
	 */
	public function handle(int $userId, string $code, string $ip): AuthenticatedUser
	{
		$user = $this->accounts->getUser($userId);
		// pokus zapsaný před ověřením (souběžné hádání kódu limit nepřekročí); úspěch ho smaže v LoginService::complete
		$attempt = $this->throttle->attempt($user->getEmail(), $ip) ?? throw new DomainError('auth.throttled');
		$secret = $user->getTotpSecret();
		if ($secret === null) {
			// TOTP mezitím vypnuté – heslo bylo ověřené, stačí dokončit
			$this->throttle->forget($attempt);
			return $this->login->complete($user);
		}
		$code = trim($code);
		$now = $this->clock->now();
		if (preg_match('~^\d{3}\s?\d{3}$~D', $code)) {
			$step = $this->totp->matchStep($secret, str_replace(' ', '', $code), $now);
			if ($step !== null && !$user->isTotpStepUsed($step)) {
				// souběžný požadavek se stejným kódem čeká na zámek a pak dostane auth.totp_invalid
				return $this->login->complete($user, function () use ($user, $step): void {
					$this->accounts->lockForUpdate($user);
					$user->useTotpStep($step);
				});
			}
		} elseif ($code !== '') {
			$hash = $this->totp->recoveryCodeHash($code);
			foreach ($this->accounts->recoveryCodesOf($userId) as $recovery) {
				if (!$recovery->isUsed() && hash_equals($recovery->getCodeHash(), $hash)) {
					return $this->login->complete($user, function () use ($recovery, $now): void {
						$this->accounts->lockForUpdate($recovery);
						$recovery->use($now);
					});
				}
			}
		}
		throw new DomainError('auth.totp_invalid');
	}
}
