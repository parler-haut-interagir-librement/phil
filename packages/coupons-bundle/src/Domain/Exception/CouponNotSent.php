<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Domain\Exception;

use RuntimeException;
use Throwable;

/**
 * A coupon drawn for a person that could not be sent to them. The coupon stays kept: sending the same campaign again
 * sends it, without drawing another.
 */
final class CouponNotSent extends RuntimeException implements CouponsException
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, 0, $previous);
    }
}
