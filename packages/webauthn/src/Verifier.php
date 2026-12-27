<?php

declare(strict_types=1);

namespace Phil\Webauthn;

use InvalidArgumentException;
use Phil\Webauthn\Exception\MalformedInput;
use Phil\Webauthn\Exception\VerificationFailed;

/**
 * The checks of WebAuthn Level 3 (§7.1 and §7.2) shared by every ceremony of a relying party: the client data of the
 * expected type answers the challenge from an allowed origin and not from a cross-origin frame, the authenticator data
 * is for this relying party identifier with the user present — and verified when required — and backup flags that agree,
 * and for an assertion the signature holds, the passkey is as eligible for backup as it was registered, and a counter
 * kept by the authenticator moves forward, since one that does not betrays a clone.
 *
 * Options, challenges, credential lookup and attestation stay with the caller.
 */
final readonly class Verifier
{
    /**
     * @param string       $rpId    the relying party identifier, a host such as `example.com`
     * @param list<string> $origins the origins the ceremonies may come from, such as `https://example.com`
     */
    public function __construct(
        public string $rpId,
        public array $origins,
        public bool $requireUserVerification = true,
    ) {
        if ('' === $rpId || [] === $origins) {
            throw new InvalidArgumentException('A relying party has an identifier and at least one origin.');
        }
    }

    /**
     * Verifies the response of `navigator.credentials.create()` but its attestation statement, which the caller reads
     * according to its policy.
     *
     * @return AuthenticatorData with the credential, whose COSE key reads as a `PublicKey`
     *
     * @throws MalformedInput     when the client data, the authenticator data or the public key cannot be read
     * @throws VerificationFailed when the response does not answer the challenge of this relying party, its backup flags
     *                            contradict each other, or it carries no credential
     */
    public function verifyRegistration(string $clientDataJson, string $authenticatorData, string $challenge): AuthenticatorData
    {
        ClientData::parse($clientDataJson)->assert(ClientData::CREATE, $challenge, $this->origins);
        $data = AuthenticatorData::parse($authenticatorData);
        $this->assertAuthenticatorData($data);

        if (null === $data->coseKey) {
            throw VerificationFailed::because('The registration carries no credential.');
        }

        PublicKey::fromCose($data->coseKey);

        return $data;
    }

    /**
     * Verifies the response of `navigator.credentials.get()` against the passkey the caller found by its identifier.
     *
     * @param int   $storedSignCount      the counter stored at the last use, 0 for an authenticator that keeps none
     * @param ?bool $storedBackupEligible whether the passkey was registered as eligible for backup, which never changes;
     *                                    null when the caller did not keep it, and then it is not checked
     *
     * @throws MalformedInput     when the client data or the authenticator data cannot be read, or the latter carries
     *                            a credential
     * @throws VerificationFailed when the response does not answer the challenge of this relying party, its signature
     *                            does not verify, its backup flags contradict each other or its registration, or its
     *                            counter went back
     */
    public function verifyAssertion(string $clientDataJson, string $authenticatorData, string $signature, string $challenge, PublicKey $publicKey, int $storedSignCount, ?bool $storedBackupEligible = null): VerifiedAssertion
    {
        $clientData = ClientData::parse($clientDataJson);
        $data = AuthenticatorData::parse($authenticatorData);

        if ($data->has(AuthenticatorData::ATTESTED_CREDENTIAL)) {
            throw MalformedInput::because('The authenticator data of an assertion carries no credential.');
        }

        $clientData->assert(ClientData::GET, $challenge, $this->origins);
        $this->assertAuthenticatorData($data);

        if (!$publicKey->verify($authenticatorData.hash('sha256', $clientDataJson, true), $signature)) {
            throw VerificationFailed::because('The signature of the passkey does not verify.');
        }

        if (null !== $storedBackupEligible && $storedBackupEligible !== $data->has(AuthenticatorData::BACKUP_ELIGIBLE)) {
            throw VerificationFailed::because('The passkey changed its backup eligibility since its registration.');
        }

        if (($data->signCount > 0 || $storedSignCount > 0) && $data->signCount <= $storedSignCount) {
            throw VerificationFailed::because('The counter of the passkey went back: the authenticator may be cloned.');
        }

        return new VerifiedAssertion(
            $data->signCount,
            $data->has(AuthenticatorData::USER_VERIFIED),
            $data->has(AuthenticatorData::BACKUP_ELIGIBLE),
            $data->has(AuthenticatorData::BACKED_UP),
        );
    }

    private function assertAuthenticatorData(AuthenticatorData $data): void
    {
        if (!hash_equals(hash('sha256', $this->rpId, true), $data->rpIdHash)) {
            throw VerificationFailed::because('The response is for another relying party.');
        }

        if (!$data->has(AuthenticatorData::USER_PRESENT)) {
            throw VerificationFailed::because('The user was not present.');
        }

        if ($this->requireUserVerification && !$data->has(AuthenticatorData::USER_VERIFIED)) {
            throw VerificationFailed::because('The user was not verified.');
        }

        if ($data->has(AuthenticatorData::BACKED_UP) && !$data->has(AuthenticatorData::BACKUP_ELIGIBLE)) {
            throw VerificationFailed::because('The passkey is backed up without being eligible for backup.');
        }
    }
}
