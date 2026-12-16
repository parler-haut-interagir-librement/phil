<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A public suffix list that cannot be read: a file missing or too large, or a text without a rule.
 */
final class InvalidPublicSuffixList extends InvalidArgumentException implements InboundMailExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
