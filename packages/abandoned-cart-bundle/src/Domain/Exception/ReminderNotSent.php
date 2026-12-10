<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Domain\Exception;

use RuntimeException;
use Throwable;

/**
 * What a sender throws when it could not send a reminder: the sweep counts the cart as failed and goes on with the
 * others. The cart is never reminded again.
 */
final class ReminderNotSent extends RuntimeException implements AbandonedCartExceptionInterface
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, previous: $previous);
    }
}
