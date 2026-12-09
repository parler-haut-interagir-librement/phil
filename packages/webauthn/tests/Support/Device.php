<?php

declare(strict_types=1);

namespace Phil\Webauthn\Tests\Support;

use OpenSSLAsymmetricKey;

/**
 * A software authenticator for the tests: a P-256 key, a credential identifier and a counter, and the client data and
 * authenticator data of the two WebAuthn ceremonies.
 */
final class Device
{
    public string $credentialId;

    public int $counter = 0;

    private readonly OpenSSLAsymmetricKey $key;

    public function __construct(
        public string $rpId = 'example.com',
        public string $origin = 'https://example.com',
        ?string $credentialId = null,
    ) {
        $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        \assert($key instanceof OpenSSLAsymmetricKey);
        $this->key = $key;
        $this->credentialId = $credentialId ?? random_bytes(16);
    }

    public function coseKey(): string
    {
        $details = openssl_pkey_get_details($this->key);
        \assert(\is_array($details) && \is_array($details['ec']) && \is_string($details['ec']['x']) && \is_string($details['ec']['y']));

        return CborEncoder::encode([1 => 2, 3 => -7, -1 => 1, -2 => CborEncoder::bytes(str_pad($details['ec']['x'], 32, "\0", \STR_PAD_LEFT)), -3 => CborEncoder::bytes(str_pad($details['ec']['y'], 32, "\0", \STR_PAD_LEFT))]);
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
     * The signature of the passkey's own key over the bytes, as a self attestation carries it.
     */
    public function signature(string $bytes): string
    {
        openssl_sign($bytes, $signature, $this->key, \OPENSSL_ALGO_SHA256);
        \assert(\is_string($signature));

        return $signature;
    }
}
