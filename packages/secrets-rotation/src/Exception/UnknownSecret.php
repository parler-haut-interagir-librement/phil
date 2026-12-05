<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Exception;

use OutOfBoundsException;

/**
 * A secret the inventory does not declare, or whose key ring the store does not hold yet.
 */
final class UnknownSecret extends OutOfBoundsException implements SecretsRotationExceptionInterface
{
    public static function undeclared(string $secret): self
    {
        return new self(\sprintf('The inventory declares no secret "%s".', $secret));
    }

    public static function uninitialized(string $secret): self
    {
        return new self(\sprintf('The store holds no key ring for secret "%s" yet: initialize it first.', $secret));
    }
}
