<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Doctrine;

use InvalidArgumentException;
use Phil\ActivitypubBundle\Domain\Exception\UnreadableKey;
use SensitiveParameter;
use SodiumException;

/**
 * Seals the private keys before the database sees them: XChaCha20-Poly1305 under the secret of the site, bound to the id
 * of the key, so that a sealed key copied to another row does not open.
 */
final readonly class KeySeal
{
    /**
     * @param string $secret 32 bytes in base64
     */
    public function __construct(
        #[SensitiveParameter]
        private string $secret,
    ) {
    }

    public function seal(string $keyId, #[SensitiveParameter] string $pem): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);

        return sodium_bin2base64($nonce.sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($pem, $keyId, $nonce, $this->key()), \SODIUM_BASE64_VARIANT_ORIGINAL);
    }

    /**
     * @throws UnreadableKey when the secret changed, or the row did
     */
    public function open(string $keyId, string $sealed): string
    {
        try {
            $bytes = sodium_base642bin($sealed, \SODIUM_BASE64_VARIANT_ORIGINAL);
            $nonce = substr($bytes, 0, \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
            $pem = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($bytes, \strlen($nonce)), $keyId, $nonce, $this->key());
        } catch (SodiumException) {
            throw UnreadableKey::sealed($keyId);
        }

        return \is_string($pem) ? $pem : throw UnreadableKey::sealed($keyId);
    }

    private function key(): string
    {
        try {
            $key = sodium_base642bin($this->secret, \SODIUM_BASE64_VARIANT_ORIGINAL);
        } catch (SodiumException) {
            $key = '';
        }

        if (\SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES !== \strlen($key)) {
            throw new InvalidArgumentException('"phil_activitypub.key_secret" must be 32 bytes in base64: make them with "openssl rand -base64 32".');
        }

        return $key;
    }
}
