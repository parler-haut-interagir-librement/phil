<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\Exception;

use RuntimeException;

/**
 * A private key that the secret of the site does not open, or that OpenSSL did not make.
 */
final class UnreadableKey extends RuntimeException implements ActivitypubException
{
    public static function sealed(string $keyId): self
    {
        return new self(\sprintf('The private key "%s" does not open with "phil_activitypub.key_secret".', $keyId));
    }

    public static function notMade(): self
    {
        $reason = openssl_error_string();

        return new self(\sprintf('OpenSSL could not make a pair of RSA keys: %s.', false === $reason ? 'no reason given' : $reason));
    }
}
