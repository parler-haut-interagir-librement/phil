<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application\Exception;

use RuntimeException;

/**
 * The team's key could not sign the client secret: not a private key, not on the P-256 curve, or a signature that is not
 * one. The message never carries the key.
 */
final class TeamKeyUnusable extends RuntimeException
{
    public static function key(): self
    {
        return new self('The team key is not an ECDSA private key on the P-256 curve.');
    }

    public static function signature(): self
    {
        return new self('The team key gave a signature that is not an ES256 one.');
    }
}
