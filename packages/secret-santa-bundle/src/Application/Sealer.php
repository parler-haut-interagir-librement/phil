<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Application;

use Phil\SecretSantaBundle\Domain\Exception\InvalidRequest;
use Phil\SecretSantaBundle\Domain\Exception\TamperedData;
use SensitiveParameter;
use SodiumException;

/**
 * Seals what the store keeps of an exchange — the draw, addresses, questions, answers — with XChaCha20-Poly1305 under
 * a key derived from the application's secret. Each value is bound to its place (exchange, row, kind) as associated
 * data: copied onto another row or another exchange, it no longer opens.
 */
final readonly class Sealer
{
    public const int MIN_SECRET_BYTES = 32;

    private const string PREFIX = 'v1.';

    /** The HKDF label: the same secret gives other keys to other uses. */
    private const string INFO = 'phil/secret-santa-bundle sealing v1';

    private string $key;

    public function __construct(#[SensitiveParameter] string $secret)
    {
        if (\strlen($secret) < self::MIN_SECRET_BYTES) {
            throw InvalidRequest::because(\sprintf('The sealing secret has at least %d bytes.', self::MIN_SECRET_BYTES));
        }

        $this->key = hash_hkdf('sha256', $secret, \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES, self::INFO);
    }

    public function seal(#[SensitiveParameter] string $plain, string ...$place): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);

        return self::PREFIX.sodium_bin2base64(
            $nonce.sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plain, $this->place($place), $nonce, $this->key),
            \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING,
        );
    }

    public function open(string $sealed, string ...$place): string
    {
        if (!str_starts_with($sealed, self::PREFIX)) {
            throw TamperedData::create();
        }

        try {
            $raw = sodium_base642bin(substr($sealed, \strlen(self::PREFIX)), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        } catch (SodiumException) {
            throw TamperedData::create();
        }

        $nonce = substr($raw, 0, \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cipher = substr($raw, \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);

        try {
            $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($cipher, $this->place($place), $nonce, $this->key);
        } catch (SodiumException) {
            throw TamperedData::create();
        }

        if (false === $plain) {
            throw TamperedData::create();
        }

        return $plain;
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return [];
    }

    /**
     * Identifiers hold no control character, so NUL separates the parts without ambiguity.
     *
     * @param array<array-key, string> $place
     */
    private function place(array $place): string
    {
        return implode("\0", $place);
    }
}
