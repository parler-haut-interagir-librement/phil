<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Infrastructure\PayPal\Exception;

use RuntimeException;
use Throwable;

/**
 * PayPal did not answer within the limits, or its answer could not be read whole. Whether the request was applied is
 * unknown: a request sent again with the same `PayPal-Request-Id` is applied once.
 */
final class PayPalUnreachable extends RuntimeException implements PayPalException
{
    public static function because(string $method, string $path, ?Throwable $previous = null): self
    {
        return new self(\sprintf('PayPal could not be reached for %s %s.', $method, $path), 0, $previous);
    }
}
