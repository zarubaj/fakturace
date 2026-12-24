<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Application\Mail\SecretSealer;
use App\Infrastructure\OAuth\OAuthServerFactory;


/**
 * Šifrování tajemství (heslo SMTP) sodium secretbox klíčem odvozeným ze šifrovacího klíče aplikace
 * (config/keys/oauth-encryption.key) – stejný postup jako u klíčů TOTP (OtphpTotp). Ztráta klíče = hesla
 * je nutné zadat znovu.
 */
final class SodiumSecretSealer implements SecretSealer
{
	private const string Prefix = 'v1:';
	private const string Purpose = 'smtp-password';


	public function __construct(
		private readonly OAuthServerFactory $keys,
	) {
	}


	public function seal(string $plain): string
	{
		$nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
		return self::Prefix . sodium_bin2base64($nonce . sodium_crypto_secretbox($plain, $nonce, $this->key()), SODIUM_BASE64_VARIANT_ORIGINAL);
	}


	public function open(string $sealed): ?string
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
			$this->key(),
		);
		return $plain === false ? null : $plain;
	}


	private function key(): string
	{
		$master = base64_decode($this->keys->encryptionKey(), true);
		if ($master === false || strlen($master) < 16) {
			throw new \LogicException('Šifrovací klíč aplikace chybí nebo je neplatný (make keys).');
		}
		return sodium_crypto_generichash('fakturace:' . self::Purpose, $master, SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
	}
}
