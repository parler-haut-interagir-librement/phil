<?php

declare(strict_types=1);

namespace Phil\WebauthnFixtures;

use Closure;

/**
 * A software authenticator with a state: a P-256 key of its own, a credential identifier and a counter that moves at
 * each sign-in. It answers the two WebAuthn ceremonies as `PublicKeyCredential.toJSON()` serializes them, with or
 * without an attestation statement, and gives their raw parts — client data, authenticator data, signature — for a
 * relying party tested on its own.
 */
final class Device
{
    /** Authenticator data flag AT: attested credential data follows (WebAuthn Level 3, section 6.1). */
    private const int ATTESTED = 0x40;

    public string $credentialId;

    public int $counter = 0;

    private readonly string $coseKey;

    private readonly string $privateKey;

    /**
     * @param bool $counts whether the counter moves at each sign-in; an authenticator that keeps it at zero does not
     * @param int  $flags  the flags of each answer: 0x01 user present, 0x04 user verified, 0x08 and 0x10 backup
     */
    public function __construct(
        public string $rpId = 'example.com',
        public string $origin = 'https://example.com',
        ?string $credentialId = null,
        public bool $counts = true,
        public int $flags = 0x05,
    ) {
        [$this->privateKey, $key] = OpenSsl::make(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->coseKey = CoseKey::ec2(...OpenSsl::point($key));
        $this->credentialId = $credentialId ?? random_bytes(16);
    }

    public function coseKey(): string
    {
        return $this->coseKey;
    }

    public function authenticatorData(int $flags, ?string $attested = null): string
    {
        return hash('sha256', $this->rpId, true).\chr($flags & 0xFF).pack('N', $this->counter).($attested ?? '');
    }

    public function clientData(string $type, string $challenge, ?string $origin = null): string
    {
        return json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $origin ?? $this->origin, 'crossOrigin' => false], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * The JSON of a registration answering the challenge, with an empty attestation statement of the format.
     */
    public function register(string $challenge, string $format = 'none'): string
    {
        return $this->registerAttested($challenge, static fn (): array => [], $format);
    }

    /**
     * The JSON of a registration answering the challenge with an attestation statement, made from the bytes it signs:
     * the authenticator data and the hash of the client data.
     *
     * @param Closure(string, self): mixed $statement
     * @param ?string                      $aaguid    16 bytes; random when null
     */
    public function registerAttested(string $challenge, Closure $statement, string $format = 'packed', ?string $aaguid = null): string
    {
        $attested = ($aaguid ?? random_bytes(16)).pack('n', \strlen($this->credentialId)).$this->credentialId.$this->coseKey;
        $authData = $this->authenticatorData($this->flags | self::ATTESTED, $attested);
        $clientData = $this->clientData('webauthn.create', $challenge);

        return $this->json([
            'clientDataJSON' => Authenticator::encode($clientData),
            'attestationObject' => Authenticator::encode(CborEncoder::encode(['fmt' => $format, 'attStmt' => $statement($authData.hash('sha256', $clientData, true), $this), 'authData' => CborEncoder::bytes($authData)])),
        ]);
    }

    /**
     * The signature of the passkey's own key over the bytes, as a self attestation carries it.
     */
    public function signature(string $bytes): string
    {
        return OpenSsl::sign($bytes, $this->privateKey);
    }

    /**
     * The JSON of a sign-in answering the challenge, the counter moved forward.
     */
    public function sign(string $challenge, ?string $userHandle = null): string
    {
        [$clientData, $authData, $signature] = $this->assertion($challenge);
        $response = [
            'clientDataJSON' => Authenticator::encode($clientData),
            'authenticatorData' => Authenticator::encode($authData),
            'signature' => Authenticator::encode($signature),
        ];

        return $this->json(null === $userHandle ? $response : $response + ['userHandle' => Authenticator::encode($userHandle)]);
    }

    /**
     * The raw parts of a sign-in, the counter moved forward: the client data, the authenticator data and the signature.
     *
     * @return array{string, string, string}
     */
    public function assertion(string $challenge): array
    {
        if ($this->counts) {
            ++$this->counter;
        }

        $authData = $this->authenticatorData($this->flags);
        $clientData = $this->clientData('webauthn.get', $challenge);

        return [$clientData, $authData, $this->signature($authData.hash('sha256', $clientData, true))];
    }

    /**
     * @param array<string, string> $response
     */
    private function json(array $response): string
    {
        $id = Authenticator::encode($this->credentialId);

        return json_encode(['id' => $id, 'rawId' => $id, 'type' => 'public-key', 'response' => $response], \JSON_THROW_ON_ERROR);
    }
}
