<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application;

use InvalidArgumentException;
use OpenSSLAsymmetricKey;
use Phil\ActivitypubBundle\Domain\ValueObject\Actor;
use SensitiveParameter;

/**
 * An actor of the site with the private key it signs its deliveries with.
 */
final readonly class LocalActor
{
    private OpenSSLAsymmetricKey $privateKey;

    /**
     * @throws InvalidArgumentException when the PEM text holds no private key
     */
    public function __construct(
        public Actor $actor,
        #[SensitiveParameter]
        string $privateKeyPem,
    ) {
        $key = openssl_pkey_get_private($privateKeyPem);

        if (false === $key) {
            throw new InvalidArgumentException(\sprintf('The private key of "%s" is not a PEM private key.', $actor->id->value));
        }

        $this->privateKey = $key;
    }

    /**
     * The RSA signature of a text, with SHA-256, in bytes.
     */
    public function signature(string $text): string
    {
        openssl_sign($text, $signature, $this->privateKey, \OPENSSL_ALGO_SHA256);

        \assert(\is_string($signature));

        return $signature;
    }
}
