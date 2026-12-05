<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application\Exception;

use RuntimeException;
use Throwable;

/**
 * Apple's signing keys could not be read, and no copy younger than a day was kept: no token of Apple's can be checked
 * until they can.
 */
final class KeysUnavailable extends RuntimeException
{
    public static function because(Throwable $previous): self
    {
        return new self("Apple's signing keys could not be read.", previous: $previous);
    }

    public static function unusable(): self
    {
        return new self("Apple's key set holds no RSA signing key.");
    }

    public static function stale(): self
    {
        return new self("Apple's signing keys could not be read lately, and no copy younger than a day is kept.");
    }
}
