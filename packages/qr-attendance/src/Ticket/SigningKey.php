<?php

declare(strict_types=1);

namespace Phil\QrAttendance\Ticket;

use Phil\QrAttendance\Base64Url;
use Phil\QrAttendance\Exception\InvalidQrAttendance;
use Phil\QrAttendance\KeyId;
use SensitiveParameter;

/**
 * The Ed25519 secret key that signs ticket codes, kept by the server that issues them and nowhere else: whoever holds
 * it can sign a ticket for anyone. Its {@see VerifyingKey} is public and goes to every device that checks codes.
 *
 * Its secret stays out of dumps and stack traces.
 */
final readonly class SigningKey
{
    /**
     * @param non-empty-string $secretKey
     */
    private function __construct(
        public KeyId $id,
        #[SensitiveParameter]
        private string $secretKey,
    ) {
    }

    /**
     * A new key pair drawn by libsodium.
     *
     * @throws InvalidQrAttendance
     */
    public static function generate(string $id): self
    {
        return new self(KeyId::of($id), sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));
    }

    /**
     * A key from its 64 bytes of libsodium secret key.
     *
     * @throws InvalidQrAttendance
     */
    public static function fromSecretKey(string $id, #[SensitiveParameter] string $secretKey): self
    {
        if (\SODIUM_CRYPTO_SIGN_SECRETKEYBYTES !== \strlen($secretKey)) {
            throw InvalidQrAttendance::because(\sprintf('An Ed25519 secret key is %d bytes.', \SODIUM_CRYPTO_SIGN_SECRETKEYBYTES));
        }

        return new self(KeyId::of($id), $secretKey);
    }

    /**
     * A key from its secret key in URL-safe base64 without padding, as {@see self::toBase64()} writes it for an
     * environment variable or a secret vault.
     *
     * @throws InvalidQrAttendance
     */
    public static function fromBase64(string $id, #[SensitiveParameter] string $secretKey): self
    {
        return self::fromSecretKey($id, Base64Url::decode($secretKey) ?? throw InvalidQrAttendance::because('An Ed25519 secret key is written in URL-safe base64 without padding.'));
    }

    /**
     * The secret key in URL-safe base64 without padding, to store in a secret vault.
     */
    public function toBase64(): string
    {
        return Base64Url::encode($this->secretKey);
    }

    /**
     * The public half, under the same identifier, for the devices that check codes.
     */
    public function verifyingKey(): VerifyingKey
    {
        return VerifyingKey::of($this->id->value, sodium_crypto_sign_publickey_from_secretkey($this->secretKey));
    }

    /**
     * The detached Ed25519 signature of a message.
     */
    public function sign(string $message): string
    {
        return sodium_crypto_sign_detached($message, $this->secretKey);
    }

    /**
     * @return array{id: string}
     */
    public function __debugInfo(): array
    {
        return ['id' => $this->id->value];
    }
}
