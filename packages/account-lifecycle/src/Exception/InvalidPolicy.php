<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Exception;

use InvalidArgumentException;

/**
 * A lifecycle policy whose durations do not hold together, or a runner missing what its policy asks for.
 */
final class InvalidPolicy extends InvalidArgumentException implements AccountLifecycleExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self('Invalid account lifecycle policy: '.$reason.'.');
    }
}
