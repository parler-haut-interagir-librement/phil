<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Exception;

use InvalidArgumentException;

/**
 * Keep-alive keys that cannot sign safely: none, more than 32, or one shorter than 32 bytes.
 */
final class InvalidKeys extends InvalidArgumentException implements AccountLifecycleExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self('Invalid keep-alive keys: '.$reason.'.');
    }
}
