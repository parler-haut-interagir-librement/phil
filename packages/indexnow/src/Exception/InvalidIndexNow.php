<?php

declare(strict_types=1);

namespace Phil\Indexnow\Exception;

use InvalidArgumentException;

/**
 * A key, a site, a list of addresses or an endpoint the library refuses.
 */
final class InvalidIndexNow extends InvalidArgumentException implements IndexNowExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
