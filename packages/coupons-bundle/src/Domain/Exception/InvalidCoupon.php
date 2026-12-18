<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Domain\Exception;

use InvalidArgumentException;
use Phil\Ddd\Exception\DomainError;

/**
 * A value the coupons refuse: a code, a format, an offer or terms that cannot be, or a row of the store that was
 * changed by hand.
 */
final class InvalidCoupon extends InvalidArgumentException implements CouponsException, DomainError
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
