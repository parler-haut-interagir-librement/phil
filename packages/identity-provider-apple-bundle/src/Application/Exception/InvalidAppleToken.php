<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application\Exception;

use RuntimeException;

/**
 * A token that is not one Apple signed: malformed, too long, of another algorithm, of an unknown key, or whose signature
 * does not hold.
 */
final class InvalidAppleToken extends RuntimeException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
