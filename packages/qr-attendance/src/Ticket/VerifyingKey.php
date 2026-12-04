<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Ticket;

use Phil\QrAttendance\Base64Url;
use Phil\QrAttendance\Exception\InvalidQrAttendance;
use Phil\QrAttendance\KeyId;

/**
 * The Ed25519 public key that checks the ticket codes of one {@see SigningKey}. It is not a secret: it can be printed
 * in a device's configuration, and it lets nobody sign.
 */
final readonly class VerifyingKey
{
    /**
     * @param non-empty-string $publicKey
     */
    private function __construct(
        public KeyId $id,
        public string $publicKey,
    ) {
    }

    /**
     * A key from its 32 bytes of libsodium public key.
     *
     * @throws InvalidQrAttendance
     */
    public static function of(string $id, string $publicKey): self
    {
        if (\SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES !== \strlen($publicKey)) {
            throw InvalidQrAttendance::because(\sprintf('An Ed25519 public key is %d bytes.', \SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES));
        }

        return new self(KeyId::of($id), $publicKey);
    }

    /**
     * A key from its public key in URL-safe base64 without padding, as {@see self::toBase64()} writes it.
     *
     * @throws InvalidQrAttendance
     */
    public static function fromBase64(string $id, string $publicKey): self
    {
        return self::of($id, Base64Url::decode($publicKey) ?? throw InvalidQrAttendance::because('An Ed25519 public key is written in URL-safe base64 without padding.'));
    }

    /**
     * The public key in URL-safe base64 without padding, for a device's configuration.
     */
    public function toBase64(): string
    {
        return Base64Url::encode($this->publicKey);
    }

    /**
     * Whether a detached signature of a message was made by the secret half of this key.
     */
    public function verifies(string $message, string $signature): bool
    {
        return \SODIUM_CRYPTO_SIGN_BYTES === \strlen($signature) && sodium_crypto_sign_verify_detached($signature, $message, $this->publicKey);
    }
}
