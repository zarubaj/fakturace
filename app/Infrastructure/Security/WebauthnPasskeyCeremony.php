<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Application\Account\PasskeyCeremony;
use App\Application\Account\PasskeyChallenge;
use App\Application\Account\PasskeyRelyingParty;
use App\Application\Account\VerifiedPasskey;
use App\Model\Shared\DomainError;
use Nette\Utils\Json;
use Nette\Utils\JsonException;
use Symfony\Component\Serializer\Encoder\JsonEncode;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\SerializerInterface;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AttestationStatement\NoneAttestationStatementSupport;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;


/**
 * WebAuthn přes web-auth/webauthn-lib: passkey = discoverable credential s ověřením uživatele (PIN, biometrie),
 * bez atestace (attestation none), algoritmy ES256 a RS256. Origin musí odpovídat požadavku;
 * HTTP je povolené jen pro hosty v $insecureHosts (localhost, E2E).
 */
final class WebauthnPasskeyCeremony implements PasskeyCeremony
{
	private const int Timeout = 120_000;

	private readonly SerializerInterface $serializer;


	/** @param list<string> $insecureHosts */
	public function __construct(
		private readonly array $insecureHosts = ['localhost'],
	) {
		$this->serializer = new WebauthnSerializerFactory(new AttestationStatementSupportManager([new NoneAttestationStatementSupport]))->create();
	}


	public function registrationOptions(PasskeyRelyingParty $rp, string $userHandle, string $userName, string $displayName, array $excludeCredentialIds): PasskeyChallenge
	{
		$options = PublicKeyCredentialCreationOptions::create(
			PublicKeyCredentialRpEntity::create($rp->name, $rp->id),
			PublicKeyCredentialUserEntity::create($userName, $userHandle, $displayName),
			random_bytes(32),
			pubKeyCredParams: [
				PublicKeyCredentialParameters::createPk(-7), // ES256
				PublicKeyCredentialParameters::createPk(-257), // RS256
			],
			authenticatorSelection: AuthenticatorSelectionCriteria::create(
				userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
				residentKey: AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_REQUIRED,
			),
			attestation: PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
			excludeCredentials: array_map(
				static fn(string $id) => PublicKeyCredentialDescriptor::create(PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY, self::decode($id)),
				$excludeCredentialIds,
			),
			timeout: self::Timeout,
		);
		return $this->challenge($options);
	}


	public function verifyRegistration(PasskeyRelyingParty $rp, string $state, string $credentialJson): VerifiedPasskey
	{
		try {
			$options = $this->serializer->deserialize($state, PublicKeyCredentialCreationOptions::class, 'json');
			$credential = $this->serializer->deserialize($credentialJson, PublicKeyCredential::class, 'json');
			$response = $credential->response;
			if (!$response instanceof AuthenticatorAttestationResponse) {
				throw new DomainError('passkey.invalid');
			}
			$record = AuthenticatorAttestationResponseValidator::create($this->ceremonies($rp)->creationCeremony())
				->check($response, $options, $rp->id);
			return new VerifiedPasskey(self::encode($record->publicKeyCredentialId), $this->serialize($record));
		} catch (DomainError $e) {
			throw $e;
		} catch (\Throwable $e) {
			throw new DomainError('passkey.invalid', [], $e);
		}
	}


	public function loginOptions(PasskeyRelyingParty $rp): PasskeyChallenge
	{
		return $this->challenge(PublicKeyCredentialRequestOptions::create(
			random_bytes(32),
			rpId: $rp->id,
			userVerification: PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
			timeout: self::Timeout,
		));
	}


	public function credentialIdOf(string $credentialJson): ?string
	{
		try {
			$data = Json::decode($credentialJson, forceArrays: true);
		} catch (JsonException) {
			return null;
		}
		$id = is_array($data) ? ($data['rawId'] ?? $data['id'] ?? null) : null;
		return is_string($id) && preg_match('~^[A-Za-z0-9_-]{16,255}$~D', $id) ? rtrim($id, '=') : null;
	}


	public function verifyLogin(PasskeyRelyingParty $rp, string $state, string $credentialJson, string $record, string $userHandle): string
	{
		try {
			$options = $this->serializer->deserialize($state, PublicKeyCredentialRequestOptions::class, 'json');
			$credential = $this->serializer->deserialize($credentialJson, PublicKeyCredential::class, 'json');
			$stored = $this->serializer->deserialize($record, CredentialRecord::class, 'json');
			$response = $credential->response;
			if (!$response instanceof AuthenticatorAssertionResponse) {
				throw new DomainError('passkey.invalid');
			}
			// passkey musí patřit uživateli, kterému je přiřazený (user handle z authenticatoru)
			if ($response->userHandle !== null && !hash_equals($userHandle, $response->userHandle)) {
				throw new DomainError('passkey.invalid');
			}
			$updated = AuthenticatorAssertionResponseValidator::create($this->ceremonies($rp)->requestCeremony())
				->check($stored, $response, $options, $rp->id, $userHandle);
			return $this->serialize($updated);
		} catch (DomainError $e) {
			throw $e;
		} catch (\Throwable $e) {
			throw new DomainError('passkey.invalid', [], $e);
		}
	}


	private function ceremonies(PasskeyRelyingParty $rp): CeremonyStepManagerFactory
	{
		$factory = new CeremonyStepManagerFactory;
		$factory->setAllowedOrigins([$rp->origin]);
		$factory->setSecuredRelyingPartyId($this->insecureHosts);
		return $factory;
	}


	private function challenge(PublicKeyCredentialCreationOptions|PublicKeyCredentialRequestOptions $options): PasskeyChallenge
	{
		$json = $this->serialize($options);
		/** @var array<string, mixed> $data */
		$data = Json::decode($json, forceArrays: true);
		return new PasskeyChallenge($data, $json);
	}


	private function serialize(object $object): string
	{
		return $this->serializer->serialize($object, 'json', [
			AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
			JsonEncode::OPTIONS => JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
		]);
	}


	private static function encode(string $binary): string
	{
		return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
	}


	private static function decode(string $base64url): string
	{
		return (string) base64_decode(strtr($base64url, '-_', '+/'), true);
	}
}
