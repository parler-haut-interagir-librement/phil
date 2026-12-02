<?php

declare(strict_types=1);

namespace Phil\TrustLevels\Exception;

use RuntimeException;

/**
 * No member wears this pseudonym in this context.
 */
final class UnknownPseudonym extends RuntimeException implements TrustLevelsExceptionInterface
{
    public static function in(string $context): self
    {
        return new self(\sprintf('No member wears this pseudonym in the context "%s".', $context));
    }
}
