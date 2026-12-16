<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A raw message that cannot be kept: a key that is not a SHA-256 in hexadecimal, or a recipient that is not an address.
 */
final class InvalidStoredMessage extends InvalidArgumentException implements InboundMailExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
