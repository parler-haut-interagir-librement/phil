<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Domain\Exception;

use InvalidArgumentException;
use Phil\Ddd\Exception\DomainError;

/**
 * An address, a consent record, a policy or a sender identity the library refuses.
 */
final class InvalidAbandonedCart extends InvalidArgumentException implements AbandonedCartExceptionInterface, DomainError
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
