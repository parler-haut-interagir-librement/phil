<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Infrastructure\Stripe\Exception;

use RuntimeException;
use Throwable;

/**
 * Stripe did not answer within the limits, or its answer could not be read whole. Whether the request was applied is
 * unknown: a request sent again with the same idempotency key is applied once.
 */
final class StripeUnreachable extends RuntimeException implements StripeException
{
    public static function because(string $method, string $path, ?Throwable $previous = null): self
    {
        return new self(\sprintf('Stripe could not be reached for %s %s.', $method, $path), 0, $previous);
    }
}
