<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer\Exception;

use InvalidArgumentException;

/**
 * A value given to the library is not one it takes: a malformed identifier, a role or a reason out of bounds, a
 * transfer to the owner itself.
 */
final class InvalidTransfer extends InvalidArgumentException implements OwnershipTransferExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
