<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Infrastructure\Subscription;

use SensitiveParameter;
use SodiumException;

/**
 * Seals the token of a subscription with the address of its link, with XSalsa20-Poly1305 under a key derived for this
 * use alone: the emails of a subscription give both back, and the database keeps neither in clear.
 */
final readonly class SubscriptionSeal
{
    private const string KEY_LABEL = 'phil_share_links.subscription';

    private string $key;

    public function __construct(#[SensitiveParameter] string $secret)
    {
        $this->key = hash_hkdf('sha256', $secret, \SODIUM_CRYPTO_SECRETBOX_KEYBYTES, self::KEY_LABEL);
    }

    public function seal(#[SensitiveParameter] string $token, #[SensitiveParameter] string $address): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return sodium_bin2base64($nonce.sodium_crypto_secretbox($token."\0".$address, $nonce, $this->key), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    /**
     * @return ?array{string, string} the token and the address of the link, or null when the seal was altered
     */
    public function open(#[SensitiveParameter] string $sealed): ?array
    {
        try {
            $bytes = sodium_base642bin($sealed, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
            $opened = sodium_crypto_secretbox_open(substr($bytes, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($bytes, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $this->key);
        } catch (SodiumException) {
            return null;
        }

        if (false === $opened) {
            return null;
        }

        $parts = explode("\0", $opened, 2);

        return 2 === \count($parts) ? [$parts[0], $parts[1]] : null;
    }
}
