<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Application\Account\Totp;
use App\Infrastructure\OAuth\OAuthServerFactory;
use App\Model\Shared\Clock;
use OTPHP\TOTP as OtpTotp;
use Psr\Clock\ClockInterface;


/**
 * TOTP přes spomky-labs/otphp. Klíč je zašifrovaný sodium secretbox klíčem odvozeným ze šifrovacího klíče
 * aplikace (config/keys/oauth-encryption.key); záložní kódy se ukládají jako HMAC-SHA256 s odvozeným klíčem.
 */
final class OtphpTotp implements Totp
{
	private const string Prefix = 'v1:';

	/** délka klíče v bajtech (160 bitů podle RFC 4226 – 32 znaků base32 pro ruční opsání) */
	private const int SecretBytes = 20;
	private const string Alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';


	public function __construct(
		private readonly OAuthServerFactory $keys,
		private readonly Clock $clock,
	) {
	}


	public function newSealedSecret(): string
	{
		return $this->seal(OtpTotp::generate($this->psrClock(), self::SecretBytes)->getSecret());
	}


	public function displaySecret(string $sealedSecret): string
	{
		return trim(chunk_split($this->open($sealedSecret) ?? '', 4, ' '));
	}


	public function provisioningUri(string $sealedSecret, string $accountName, string $issuer): string
	{
		$totp = $this->totp($this->open($sealedSecret) ?? throw new \LogicException('Neplatný klíč TOTP.'));
		$totp->setLabel($accountName !== '' ? $accountName : '-');
		$totp->setIssuer($issuer !== '' ? $issuer : '-');
		return $totp->getProvisioningUri();
	}


	public function matchStep(string $sealedSecret, string $code, \DateTimeImmutable $at): ?int
	{
		$secret = $this->open($sealedSecret);
		if ($secret === null || !preg_match('~^\d{6}$~D', $code)) {
			return null;
		}
		$totp = $this->totp($secret);
		$period = $totp->getPeriod();
		$now = $at->getTimestamp();
		// tolerance ±1 krok (rozjeté hodiny telefonu); vrací krok, aby šlo zabránit opakovanému použití
		foreach ([0, -1, 1] as $offset) {
			$timestamp = $now + $offset * $period;
			if ($timestamp >= 0 && hash_equals($totp->at($timestamp), $code)) {
				return intdiv($timestamp, $period);
			}
		}
		return null;
	}


	public function newRecoveryCodes(int $count): array
	{
		$codes = [];
		for ($i = 0; $i < $count; $i++) {
			$code = '';
			for ($j = 0; $j < 10; $j++) {
				$code .= self::Alphabet[random_int(0, strlen(self::Alphabet) - 1)];
			}
			$codes[] = substr($code, 0, 5) . '-' . substr($code, 5);
		}
		return $codes;
	}


	public function recoveryCodeHash(string $code): string
	{
		$normalized = (string) preg_replace('~[^a-z0-9]~', '', mb_strtolower($code));
		return hash_hmac('sha256', $normalized, $this->key('recovery-code'));
	}


	/** @param non-empty-string $secret */
	private function totp(string $secret): OtpTotp
	{
		return OtpTotp::createFromSecret($secret, $this->psrClock());
	}


	private function seal(string $secret): string
	{
		$nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
		return self::Prefix . sodium_bin2base64($nonce . sodium_crypto_secretbox($secret, $nonce, $this->key('totp-secret')), SODIUM_BASE64_VARIANT_ORIGINAL);
	}


	/** @return non-empty-string|null null = poškozený nebo cizí klíč (jiný šifrovací klíč aplikace) */
	private function open(string $sealed): ?string
	{
		if (!str_starts_with($sealed, self::Prefix)) {
			return null;
		}
		try {
			$raw = sodium_base642bin(substr($sealed, strlen(self::Prefix)), SODIUM_BASE64_VARIANT_ORIGINAL);
		} catch (\SodiumException) {
			return null;
		}
		if (strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
			return null;
		}
		$plain = sodium_crypto_secretbox_open(
			substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
			substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
			$this->key('totp-secret'),
		);
		return $plain === false || $plain === '' ? null : $plain;
	}


	/** klíč pro daný účel odvozený ze šifrovacího klíče aplikace (BLAKE2b) */
	private function key(string $purpose): string
	{
		$master = base64_decode($this->keys->encryptionKey(), true);
		if ($master === false || strlen($master) < 16) {
			throw new \LogicException('Šifrovací klíč aplikace chybí nebo je neplatný (make keys).');
		}
		return sodium_crypto_generichash('fakturace:' . $purpose, $master, SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
	}


	private function psrClock(): ClockInterface
	{
		$clock = $this->clock;
		return new class ($clock) implements ClockInterface {
			public function __construct(
				private readonly Clock $clock,
			) {
			}


			public function now(): \DateTimeImmutable
			{
				return $this->clock->now();
			}
		};
	}
}
