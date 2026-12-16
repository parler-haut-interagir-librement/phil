<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A route whose name, address or handler cannot be used.
 */
final class InvalidRoute extends InvalidArgumentException implements InboundMailExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
