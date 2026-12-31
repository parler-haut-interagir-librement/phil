<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Exception;

use RuntimeException;
use Throwable;

/**
 * Google did not answer, or asked to come back later: the same call may succeed if it is made again.
 */
final class Unreachable extends RuntimeException implements WalletPassException
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, 0, $previous);
    }
}
