<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Infrastructure\Mailer;

use InvalidArgumentException;
use Phil\CommerceStoredValueBundle\Domain\ValueObject\GiftCardCode;
use SensitiveParameter;
use SodiumException;
use UnexpectedValueException;

/**
 * Seals the code of a gift card while its email waits to be sent, and opens it again: XChaCha20-Poly1305 of
 * libsodium, under a key derived from the application's secret for this use alone.
 *
 *     pcsv.v1.xchacha20poly1305.<base64url(nonce ‖ ciphertext)>
 *
 * - **Named and versioned.** A value of another format, version or algorithm is refused, never read as this one.
 * - **Bound to its recipient.** The address the email goes to is authenticated with the code: a sealed code moved to
 *   an email for someone else does not open.
 */
final readonly class GiftCardCodeSeal
{
    public const string PREFIX = 'pcsv.v1.xchacha20poly1305.';

    private string $key;

    /**
     * @throws InvalidArgumentException when the secret is empty
     */
    public function __construct(#[SensitiveParameter] string $secret)
    {
        if ('' === $secret) {
            throw new InvalidArgumentException('The secret the codes of gift cards are sealed with is empty.');
        }

        $this->key = hash_hkdf('sha256', $secret, \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES, 'phil_commerce_stored_value.gift_card_code');
    }

    public function seal(GiftCardCode $code, string $recipient): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $sealed = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($code->toString(), self::PREFIX.$recipient, $nonce, $this->key);

        return self::PREFIX.sodium_bin2base64($nonce.$sealed, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    /**
     * @throws UnexpectedValueException when the value is not of this format, was sealed for another recipient or under
     *                                  another secret, or was altered
     */
    public function open(#[SensitiveParameter] string $sealed, string $recipient): GiftCardCode
    {
        if (!str_starts_with($sealed, self::PREFIX)) {
            throw new UnexpectedValueException('The sealed code of a gift card is not of the format '.self::PREFIX.'<base64url>.');
        }

        $nonceLength = \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;

        try {
            $binary = sodium_base642bin(substr($sealed, \strlen(self::PREFIX)), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
            // A value too short for its nonce makes libsodium throw, as malformed base64url does.
            $code = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($binary, $nonceLength), self::PREFIX.$recipient, substr($binary, 0, $nonceLength), $this->key);
        } catch (SodiumException) {
            $code = false;
        }

        if (false === $code) {
            throw new UnexpectedValueException('The sealed code of a gift card does not open: malformed, sealed for another recipient or under another secret, or altered.');
        }

        return GiftCardCode::fromString($code);
    }
}
