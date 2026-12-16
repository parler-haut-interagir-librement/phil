<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A reply address that cannot be written: a base address or a thread outside their rules, or a secret too short.
 */
final class InvalidReplyAddress extends InvalidArgumentException implements InboundMailExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
