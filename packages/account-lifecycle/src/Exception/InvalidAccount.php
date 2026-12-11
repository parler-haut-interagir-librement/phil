<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Exception;

use InvalidArgumentException;

/**
 * An account snapshot or a lifecycle state that breaks its rules: an empty or too long identifier, moments out of order.
 */
final class InvalidAccount extends InvalidArgumentException implements AccountLifecycleExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self('Invalid account: '.$reason.'.');
    }
}
